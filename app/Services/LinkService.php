<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Link;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Activity\ActivityRecorder;
use App\Services\Activity\SubjectAction;

class LinkService
{
    public function __construct(private readonly ActivityRecorder $activity) {}

    public function add(Ticket|Task $linkable, string $url, ?string $title, User $actor): Link
    {
        $link = $linkable->links()->create([
            'user_id' => $actor->getKey(),
            'url' => $url,
            'title' => $title !== null && $title !== '' ? $title : (parse_url($url, PHP_URL_HOST) ?: $url),
        ]);

        $this->activity->record($linkable, SubjectAction::of($linkable, 'link_added'), $actor, ['url' => $url]);

        return $link;
    }

    /** @param iterable<string> $urls */
    public function addMany(Ticket|Task $linkable, iterable $urls, User $actor): void
    {
        foreach ($urls as $url) {
            if (is_string($url) && trim($url) !== '') {
                $this->add($linkable, trim($url), null, $actor);
            }
        }
    }

    public function remove(Link $link, User $actor): void
    {
        $subject = $link->linkable;
        $url = $link->url;
        $link->delete();

        if ($subject !== null) {
            $this->activity->record($subject, SubjectAction::of($subject, 'link_removed'), $actor, ['url' => $url]);
        }
    }
}
