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

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Contracts\View\View;
use App\Services\Blog\LocalBlog;
use App\Services\WordPress\BlogPost;
use App\Services\WordPress\WordPressBlog;
use App\Services\WordPress\WordPressUnavailableException;

class BlogController extends Controller
{
    public function __construct(
        private readonly WordPressBlog $blog,
        private readonly LocalBlog $localBlog,
    ) {}

    /**
     * Posts from this repository and from WordPress, newest first.
     *
     * Without WordPress, repository posts are paginated on their own. With
     * WordPress, they are listed on page 1 alongside its first page, and
     * later pages follow WordPress's own pagination.
     */
    public function index(Request $request): View
    {
        $page = max(1, (int) $request->query('page', '1'));
        $localPosts = $this->localBlog->all();
        $unavailable = false;

        if ($this->blog->isConfigured()) {
            try {
                $result = $this->blog->posts($page);
            } catch (WordPressUnavailableException $exception) {
                report($exception);
                $result = ['posts' => [], 'total_pages' => 0];
                $unavailable = true;
            }

            $posts = $result['posts'];
            $totalPages = max(1 === $page && [] !== $localPosts ? 1 : 0, $result['total_pages']);

            if (1 === $page) {
                $posts = collect($localPosts)
                    ->merge($posts)
                    ->unique('slug')
                    ->sortByDesc(fn (BlogPost $post): int => $post->publishedAt->getTimestamp())
                    ->values()
                    ->all();
            }
        } else {
            $perPage = max(1, (int) config('blog.per_page', 9));
            $posts = array_slice($localPosts, ($page - 1) * $perPage, $perPage);
            $totalPages = (int) ceil(count($localPosts) / $perPage);
        }

        // Only show the "blog is down" notice when there is nothing else to read
        $unavailable = $unavailable && [] === $posts;

        abort_if($page > 1 && [] === $posts && ! $unavailable, 404);

        return view('pages.blog.index', [
            'posts' => $posts,
            'page' => $page,
            'totalPages' => $totalPages,
            'unavailable' => $unavailable,
        ]);
    }

    public function show(string $slug): View
    {
        $post = $this->localBlog->post($slug);

        if (null === $post) {
            try {
                $post = $this->blog->post($slug);
            } catch (WordPressUnavailableException $exception) {
                report($exception);
                abort(503, 'The blog is temporarily unavailable. Please try again shortly.');
            }
        }

        abort_if(null === $post, 404);

        return view('pages.blog.show', [
            'post' => $post,
            'morePosts' => collect($this->localBlog->all())
                ->reject(fn (BlogPost $other): bool => $other->slug === $post->slug)
                ->sortByDesc(fn (BlogPost $other): int => count(array_intersect($other->services, $post->services)))
                ->take(3)
                ->values()
                ->all(),
        ]);
    }

    /**
     * Called by WordPress when a post is published, updated or deleted.
     */
    public function refresh(Request $request): JsonResponse
    {
        $secret = (string) config('services.wordpress.webhook_secret');
        $provided = (string) $request->header('X-Webhook-Secret');

        abort_if('' === $secret || ! hash_equals($secret, $provided), 403);

        $this->blog->flush();

        return response()->json(['refreshed' => true]);
    }
}
