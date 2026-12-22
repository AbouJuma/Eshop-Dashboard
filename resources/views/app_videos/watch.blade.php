<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $video->title }}{{ $businessName ? ' – '.$businessName : '' }}</title>
    <meta name="robots" content="noindex">
    <meta property="og:title" content="{{ $video->title }}">
    <meta property="og:type" content="video.other">
    @if($video->fileUrl())
        <meta property="og:video" content="{{ $video->fileUrl() }}">
        <meta property="og:video:type" content="{{ $video->fileMime() }}">
    @endif
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #0f1115; color: #e8eaed; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
        main { max-width: 1100px; margin: 0 auto; padding: 16px; }
        .player { position: relative; width: 100%; background: #000; border-radius: 10px; overflow: hidden; }
        .player video { display: block; width: 100%; max-height: 80vh; background: #000; }
        .player.yt { padding-top: 56.25%; }
        .player.yt iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
        h1 { font-size: 20px; font-weight: 600; margin: 14px 0 4px; }
        .meta { color: #9aa0a6; font-size: 14px; }
        .actions { margin-top: 12px; display: flex; gap: 8px; flex-wrap: wrap; }
        .btn { background: #2a2f37; color: #e8eaed; border: 0; border-radius: 18px; padding: 8px 14px; font-size: 14px; cursor: pointer; text-decoration: none; }
        .btn:hover { background: #3a404a; }
    </style>
</head>
<body>
<main>
    @if($video->fileUrl())
        <div class="player">
            <video controls autoplay muted playsinline preload="auto">
                <source src="{{ $video->fileUrl() }}" type="{{ $video->fileMime() }}">
                <source src="{{ $video->fileUrl() }}">
                Your browser cannot play this video. <a href="{{ $video->fileUrl() }}">Download it</a>.
            </video>
        </div>
    @else
        <div class="player yt">
            <iframe src="{{ $video->youtubeEmbed(true) }}" title="{{ $video->title }}" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
        </div>
    @endif

    <h1>{{ $video->title }}</h1>
    <div class="meta">{{ $businessName ?: 'D-WORLD' }} · {{ optional($video->created_at)->format('d M Y') }}</div>

    <div class="actions">
        <button class="btn" type="button" id="copy">Copy share link</button>
        @if($video->fileUrl())
            <a class="btn" href="{{ $video->fileUrl() }}" download="{{ $video->original_name ?: $video->file_name }}">Download</a>
        @endif
        @if($video->youtube_url)
            <a class="btn" href="{{ $video->youtube_url }}" target="_blank" rel="noopener">Open on YouTube</a>
        @endif
    </div>
</main>
<script>
    document.getElementById('copy').addEventListener('click', function () {
        var b = this, url = @json($video->shareUrl());
        var done = function () { b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy share link'; }, 1500); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(url).then(done); }
        else { var t = document.createElement('textarea'); t.value = url; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done(); }
    });
</script>
</body>
</html>
