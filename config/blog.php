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

/*
|--------------------------------------------------------------------------
| Blog posts stored in this repository
|--------------------------------------------------------------------------
|
| Every .md file in "path" is published at /blog/{file-name}. Posts start
| with a front matter block of "key: value" lines between --- markers:
|
|   title, description (meta description), excerpt, categories (comma
|   separated), services (service page keys, comma separated), published
|   and updated (YYYY-MM-DD), author, seo_title (optional)
|
| The body is Markdown. In-text links use [[target|link text]]; besides the
| targets in App\Support\InternalLinks, blog:{slug} links to another post.
| Write posts to be evergreen: no years in titles or headings.
|
| Posts from WordPress (services.wordpress.url) are listed alongside these.
|
*/

return [
    'path' => resource_path('content/blog'),

    'per_page' => 12,
];
