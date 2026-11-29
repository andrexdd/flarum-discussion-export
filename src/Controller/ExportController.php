<?php

namespace Andre\DiscussionExport\Controller;

use Flarum\Discussion\Discussion;
use Flarum\Http\RequestUtil;
use Flarum\Post\CommentPost;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class ExportController implements RequestHandlerInterface
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $params = $request->getAttribute('routeParameters');
        $discussionId = (int) Arr::get($params, 'id');
        $format = Arr::get($params, 'format', 'md');

        $discussion = Discussion::query()
            ->where('id', $discussionId)
            ->firstOrFail();

        $actor->assertCan('export', $discussion);

        $posts = CommentPost::query()
            ->where('discussion_id', $discussion->id)
            ->whereNull('hidden_at')
            ->with('user')
            ->orderBy('number')
            ->get();

        return match ($format) {
            'html' => $this->asHtml($discussion, $posts, $request),
            'pdf'  => $this->asPdf($discussion, $posts, $request),
            default => $this->asMarkdown($discussion, $posts),
        };
    }

    private function asMarkdown(Discussion $discussion, $posts): ResponseInterface
    {
        $lines = [];
        $lines[] = '# '.str_replace('#', '\\#', $discussion->title);
        $lines[] = '';
        $lines[] = 'Exported from discussion #'.$discussion->id;
        $lines[] = '';
        $lines[] = '---';
        $lines[] = '';

        foreach ($posts as $post) {
            $username = $post->user?->username ?? 'Guest';
            $date = $post->created_at->toDateTimeString();
            $content = $post->content ?? '';

            $lines[] = '## '.$username.'  <sub>'.$date.'</sub>';
            $lines[] = '';
            $lines[] = $content;
            $lines[] = '';
            $lines[] = '---';
            $lines[] = '';
        }

        $filename = $this->safeFilename($discussion->title).'.md';

        $response = new Response();
        $response->getBody()->write(implode("\n", $lines));

        return $response
            ->withHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    private function asHtml(Discussion $discussion, $posts, ServerRequestInterface $request): ResponseInterface
    {
        $title = htmlspecialchars($discussion->title, ENT_QUOTES, 'UTF-8');
        $html = $this->buildHtmlDocument($title, $discussion, $posts, $request);
        $filename = $this->safeFilename($discussion->title).'.html';

        $response = new Response();
        $response->getBody()->write($html);

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    private function asPdf(Discussion $discussion, $posts, ServerRequestInterface $request): ResponseInterface
    {
        $title = htmlspecialchars($discussion->title, ENT_QUOTES, 'UTF-8');
        $html = $this->buildHtmlDocument($title, $discussion, $posts, $request, forPrint: true);
        $filename = $this->safeFilename($discussion->title).'.pdf';

        $response = new Response();
        $response->getBody()->write($html);

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Content-Disposition', 'inline; filename="'.$filename.'"')
            ->withHeader('X-Andre-Export-Format', 'pdf');
    }

    private function buildHtmlDocument(
        string $title,
        Discussion $discussion,
        $posts,
        ServerRequestInterface $request,
        bool $forPrint = false
    ): string {
        $printScript = $forPrint
            ? '<script>window.addEventListener("load",function(){window.print();});</script>'
            : '';

        $rows = '';
        foreach ($posts as $post) {
            $username = htmlspecialchars($post->user?->username ?? 'Guest', ENT_QUOTES, 'UTF-8');
            $date = htmlspecialchars($post->created_at->toFormattedDateString(), ENT_QUOTES, 'UTF-8');
            $body = $post->formatContent($request);

            $rows .= <<<HTML
<article class="post">
  <header class="post-header">
    <span class="post-author">{$username}</span>
    <span class="post-date">{$date}</span>
  </header>
  <div class="post-body">{$body}</div>
</article>
HTML;
        }

        $exportedAt = htmlspecialchars(now()->toDateTimeString(), ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$title}</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;color:#1a1a1d;background:#fff;max-width:800px;margin:0 auto;padding:40px 24px}
h1{font-size:24px;font-weight:700;margin-bottom:8px;line-height:1.3}
.meta{font-size:13px;color:#888;margin-bottom:36px}
.post{border:1px solid #e8e8ea;border-radius:6px;margin-bottom:20px;overflow:hidden}
.post-header{display:flex;align-items:center;gap:12px;padding:10px 16px;background:#f8f8f9;border-bottom:1px solid #e8e8ea}
.post-author{font-weight:600;font-size:14px}
.post-date{font-size:12px;color:#999;margin-left:auto}
.post-body{padding:16px;line-height:1.65}
.post-body p{margin-bottom:12px}
.post-body p:last-child{margin-bottom:0}
.post-body pre{background:#f4f4f6;border-radius:4px;padding:12px;overflow-x:auto;font-size:13px;margin:12px 0}
.post-body code{background:#f4f4f6;padding:1px 5px;border-radius:3px;font-size:13px}
.post-body pre code{background:none;padding:0}
.post-body blockquote{border-left:3px solid #d8d8db;padding-left:14px;color:#666;margin:12px 0}
.post-body img{max-width:100%;height:auto;border-radius:4px}
.post-body a{color:#4d4dc8}
@media print{
  body{max-width:100%;padding:20px}
  .post{page-break-inside:avoid}
}
</style>
{$printScript}
</head>
<body>
<h1>{$title}</h1>
<p class="meta">Discussion #{$discussion->id} &middot; {$posts->count()} posts &middot; Exported {$exportedAt}</p>
{$rows}
</body>
</html>
HTML;
    }

    private function safeFilename(string $title): string
    {
        $safe = preg_replace('/[^\w\-]+/', '-', $title);
        $safe = trim($safe, '-');
        $safe = mb_substr($safe, 0, 60);

        return $safe ?: 'discussion';
    }
}
