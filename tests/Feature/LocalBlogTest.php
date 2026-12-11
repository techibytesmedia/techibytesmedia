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

use App\Support\InternalLinks;
use App\Services\Blog\LocalBlog;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config()->set([
        'app.url' => 'https://techibytesmedia.test',
        'services.wordpress.url' => '',
    ]);

    Http::preventStrayRequests();
});

/**
 * @return list<string>
 */
function local_post_files(): array
{
    return glob(resource_path('content/blog/*.md')) ?: [];
}

test('the repository has blog posts', function (): void {
    expect(local_post_files())->not->toBeEmpty();
});

test('the blog lists repository posts without WordPress', function (): void {
    $posts = app(LocalBlog::class)->all();

    $response = $this->get(route('blog'))->assertSuccessful()->assertDontSee('data-testid="blog-empty"', false);

    foreach ($posts as $post) {
        $response->assertSee(route('blog.show', $post->slug), false);
    }
});

test('every repository post renders with article metadata, contents and internal links', function (): void {
    foreach (app(LocalBlog::class)->all() as $post) {
        $this->get(route('blog.show', $post->slug))
            ->assertSuccessful()
            ->assertSee('<link rel="canonical" href="https://techibytesmedia.test/blog/' . $post->slug . '">', false)
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertSee('"@type":"BlogPosting"', false)
            ->assertSee('data-testid="blog-toc"', false)
            ->assertSee('data-testid="more-post"', false)
            ->assertSee('data-testid="related-service"', false)
            ->assertSee(route('contact'), false)
            ->assertDontSee('[[', false)
            ->assertDontSee(']]', false);
    }
});

test('posts link to the service pages they are about', function (): void {
    foreach (app(LocalBlog::class)->all() as $post) {
        expect($post->services)->not->toBeEmpty();

        $response = $this->get(route('blog.show', $post->slug));

        foreach ($post->services as $service) {
            expect(config("service-pages.items.{$service}"))->not->toBeNull("{$post->slug} lists unknown service {$service}");
            $response->assertSee(route('services.show', $service), false);
        }
    }
});

test('every in-text link in a post points to a page that exists', function (): void {
    foreach (local_post_files() as $file) {
        preg_match_all(InternalLinks::PATTERN, (string) file_get_contents($file), $matches);

        foreach ($matches[1] as $target) {
            expect(InternalLinks::url($target))->not->toBeNull(basename($file) . " links to unknown target {$target}");
        }
    }
});

test('posts are evergreen: no years in titles, headings or descriptions', function (): void {
    foreach (local_post_files() as $file) {
        $lines = preg_split('/\R/', (string) file_get_contents($file)) ?: [];

        foreach ($lines as $line) {
            if (preg_match('/^(title|seo_title|description|excerpt):|^#{1,6} /', $line)) {
                expect($line)->not->toMatch('/\b(19|20)\d{2}\b/', basename($file) . ": {$line}");
            }
        }
    }
});

test('repository posts are listed in the sitemap', function (): void {
    $response = $this->get('/sitemap.xml')->assertSuccessful();

    foreach (app(LocalBlog::class)->all() as $post) {
        $response->assertSee('<loc>https://techibytesmedia.test/blog/' . $post->slug . '</loc>', false);
    }
});

test('blog links resolve only for posts that exist', function (): void {
    $slug = app(LocalBlog::class)->all()[0]->slug;

    expect(InternalLinks::url("blog:{$slug}"))->toBe(route('blog.show', $slug))
        ->and(InternalLinks::url('blog:no-such-post'))->toBeNull();
});

test('an unknown post still returns not found', function (): void {
    $this->get(route('blog.show', 'no-such-post'))->assertNotFound();
});

test('readers never see a publication date on the blog', function (): void {
    $post = app(LocalBlog::class)->all()[0];
    $visibleDate = $post->publishedAt->format('F j, Y');
    $shortDate = $post->publishedAt->format('M j, Y');

    $this->get(route('blog'))->assertSuccessful()->assertDontSee($shortDate)->assertDontSee('<time', false);

    $this->get(route('blog.show', $post->slug))
        ->assertSuccessful()
        ->assertDontSee($visibleDate)
        ->assertDontSee('<time', false)
        // Search engines still get the dates
        ->assertSee('"datePublished":"' . $post->publishedAt->toAtomString() . '"', false);
});

test('posts with a questions section publish FAQ schema and use US English', function (): void {
    $post = app(LocalBlog::class)->post('how-much-does-a-website-cost');

    expect($post->faqs())->not->toBeEmpty();

    $this->get(route('blog.show', $post->slug))
        ->assertSuccessful()
        ->assertSee('<html lang="en-US"', false)
        ->assertSee('<link rel="alternate" hreflang="en-us"', false)
        ->assertSee('"@type":"FAQPage"', false)
        ->assertSee('"name":"' . $post->faqs()[0]['q'] . '"', false)
        ->assertSee('"inLanguage":"en-US"', false)
        ->assertSee('"@type":"BusinessAudience"', false);
});
