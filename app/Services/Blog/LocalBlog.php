<?php

/*
 *
 *   Created by Techibytes Media Development Team
 *   Copyright Ⓒ 2026. All rights reserved, https://techibytesmedia.com/
 *   Project: techibytesmedia
 *
 *   Licensed under the Apache License, Version 2.0 (the "License"); you may not use this file
 *   except in compliance with the License. You may obtain a copy of the License at
 *   https://www.apache.org/licenses/LICENSE-2.0. Unless required by applicable law or agreed to in writing, software
 *    distributed under the License is distributed on an "AS IS" BASIS, WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND,
 *    either express or implied. See the License for the specific language governing permissions and
 *    limitations under the License.
 * /
 */

declare(strict_types = 1);

namespace App\Services\Blog;

use RuntimeException;
use Carbon\CarbonImmutable;
use App\Support\InternalLinks;
use App\Services\WordPress\BlogPost;
use League\CommonMark\Environment\Environment;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;

/**
 * Blog posts written as Markdown files in this repository (see config/blog.php).
 *
 * Posts are parsed once per change of the files and kept in memory for the
 * rest of the request.
 */
class LocalBlog
{
    /** @var array<string, BlogPost>|null */
    private ?array $posts = null;

    /**
     * Every post, newest first.
     *
     * @return list<BlogPost>
     */
    public function all(): array
    {
        return array_values($this->load());
    }

    public function post(string $slug): ?BlogPost
    {
        return $this->load()[$slug] ?? null;
    }

    public function exists(string $slug): bool
    {
        return array_key_exists($slug, $this->slugs());
    }

    /**
     * Slugs found on disk, without parsing the posts (used to resolve links
     * between posts while a post is itself being parsed).
     *
     * @return array<string, true>
     */
    public function slugs(): array
    {
        $slugs = [];

        foreach ($this->files() as $file) {
            $slugs[basename($file, '.md')] = true;
        }

        return $slugs;
    }

    /**
     * @return array<string, BlogPost>
     */
    private function load(): array
    {
        if (null !== $this->posts) {
            return $this->posts;
        }

        $posts = [];

        foreach ($this->files() as $file) {
            $post = $this->parse($file);
            $posts[$post->slug] = $post;
        }

        uasort($posts, fn (BlogPost $a, BlogPost $b): int => $b->publishedAt <=> $a->publishedAt ?: strcmp($a->title, $b->title));

        return $this->posts = $posts;
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        $path = (string) config('blog.path');

        if ('' === $path || ! is_dir($path)) {
            return [];
        }

        $files = glob(mb_rtrim($path, '/') . '/*.md') ?: [];
        sort($files);

        return array_values(array_filter($files, fn (string $file): bool => ! str_starts_with(basename($file), '_')));
    }

    private function parse(string $file): BlogPost
    {
        $source = (string) file_get_contents($file);

        if ( ! preg_match('/\A---\R(.*?)\R---\R(.*)\z/s', $source, $parts)) {
            throw new RuntimeException("Blog post {$file} has no front matter block.");
        }

        $meta = $this->frontMatter($parts[1]);
        $slug = basename($file, '.md');

        foreach (['title', 'description', 'published'] as $required) {
            if ('' === ($meta[$required] ?? '')) {
                throw new RuntimeException("Blog post {$slug} is missing \"{$required}\" in its front matter.");
            }
        }

        $published = CarbonImmutable::parse($meta['published'], 'UTC');

        return new BlogPost(
            slug: $slug,
            title: $meta['title'],
            excerpt: $meta['excerpt'] ?? $meta['description'],
            content: $this->html($parts[2]),
            publishedAt: $published,
            modifiedAt: isset($meta['updated']) ? CarbonImmutable::parse($meta['updated'], 'UTC') : $published,
            author: $meta['author'] ?? null,
            imageUrl: isset($meta['image']) ? asset($meta['image']) : null,
            imageAlt: $meta['image_alt'] ?? null,
            categories: $this->list($meta['categories'] ?? ''),
            seoTitle: $meta['seo_title'] ?? null,
            seoDescription: $meta['description'],
            services: $this->list($meta['services'] ?? ''),
        );
    }

    /**
     * @return array<string, string>
     */
    private function frontMatter(string $block): array
    {
        $meta = [];

        foreach (preg_split('/\R/', $block) ?: [] as $line) {
            if ('' === mb_trim($line) || str_starts_with(mb_ltrim($line), '#')) {
                continue;
            }

            [$key, $value] = array_pad(explode(':', $line, 2), 2, '');
            $value = mb_trim($value);

            // Allow values wrapped in quotes so they can contain a colon at the start or end
            if (mb_strlen($value) >= 2 && in_array($value[0], ['"', "'"], true) && $value[-1] === $value[0]) {
                $value = mb_substr($value, 1, -1);
            }

            $meta[mb_trim($key)] = $value;
        }

        return $meta;
    }

    /**
     * @return list<string>
     */
    private function list(string $value): array
    {
        return array_values(array_filter(array_map(mb_trim(...), explode(',', $value)), fn (string $item): bool => '' !== $item));
    }

    private function html(string $markdown): string
    {
        // [[target|text]] becomes a Markdown link; unknown targets stay as plain text
        $markdown = (string) preg_replace_callback(InternalLinks::PATTERN, function (array $match): string {
            $url = InternalLinks::url($match[1]);

            return null === $url ? $match[2] : '[' . $match[2] . '](' . $url . ')';
        }, $markdown);

        $environment = new Environment([
            'html_input' => 'allow',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'min_heading_level' => 2,
                'max_heading_level' => 3,
                'insert' => 'none',
                'apply_id_to_heading' => true,
                'id_prefix' => '',
                'fragment_prefix' => '',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());
        $environment->addExtension(new StrikethroughExtension());
        $environment->addExtension(new HeadingPermalinkExtension());

        $html = (string) new MarkdownConverter($environment)->convert($markdown);

        // Wrap tables so wide ones scroll on small screens
        return str_replace(['<table>', '</table>'], ['<div class="table-scroll"><table>', '</table></div>'], $html);
    }
}
