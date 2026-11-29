<?php

use Andre\DiscussionExport\Controller\ExportController;
use Andre\DiscussionExport\Policy\DiscussionExportPolicy;
use Flarum\Discussion\Discussion;
use Flarum\Extend;

return [
    (new Extend\Routes('api'))
        ->get('/discussions/{id:\d+}/export/{format:md|html|pdf}', 'discussions.export', ExportController::class),

    (new Extend\Policy())
        ->modelPolicy(Discussion::class, DiscussionExportPolicy::class),

    (new Extend\Settings())
        ->default('discussion-export.allow_members', false),
];
