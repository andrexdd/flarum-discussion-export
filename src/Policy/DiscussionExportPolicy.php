<?php

namespace Andre\DiscussionExport\Policy;

use Flarum\Discussion\Discussion;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

class DiscussionExportPolicy extends AbstractPolicy
{
    public function export(User $actor, Discussion $discussion): ?string
    {
        if ($actor->hasPermission('discussion.export')) {
            return $this->allow();
        }

        return null;
    }
}
