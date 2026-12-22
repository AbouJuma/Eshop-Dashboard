@extends('layouts.app')
@section('title', 'App Store Videos')

@section('content')
<section class="content-header">
    <h1>App Store Videos
        <small>Videos and texts used for Google Play / App Store declarations and listings</small>
    </h1>
</section>

<section class="content">
    <div class="callout callout-info">
        Keep here every video Google or Apple asked for (for example the <strong>Foreground service (location)</strong> video),
        with the link you gave them and the text you wrote in the declaration, so you can find and reuse them at the next review.
        Google prefers a <strong>YouTube link set to Unlisted</strong>.
        Every video has a <strong>Public link</strong>: anyone you send it to can watch straight away, without logging in.
        The declaration text below each video stays private to the portal.
    </div>

    @component('components.widget', ['class' => 'box-primary', 'title' => 'Videos'])
        @slot('tool')
            <div class="box-tools">
                <a class="btn btn-block btn-primary" href="{{ route('app-videos.create') }}">
                    <i class="fa fa-plus"></i> Add video</a>
            </div>
        @endslot

        @forelse($videos as $video)
            <div class="row" style="border-bottom:1px solid #eee; padding:14px 0;">
                <div class="col-md-5">
                    @if($video->youtubeId())
                        <div style="position:relative; padding-top:56.25%;">
                            <iframe src="https://www.youtube-nocookie.com/embed/{{ $video->youtubeId() }}" title="{{ $video->title }}"
                                    style="position:absolute; inset:0; width:100%; height:100%; border:0;" loading="lazy"
                                    allow="encrypted-media; picture-in-picture" allowfullscreen></iframe>
                        </div>
                    @elseif($video->fileUrl())
                        <video src="{{ $video->fileUrl() }}" controls preload="metadata" style="width:100%; max-height:320px; background:#000;"></video>
                    @else
                        <div class="text-muted" style="padding:40px; text-align:center; background:#f7f7f7;">
                            <i class="fa fa-film fa-2x"></i><br>No preview for this link
                        </div>
                    @endif
                </div>
                <div class="col-md-7">
                    <h4 style="margin-top:0;">{{ $video->title }}
                        <span class="label label-info" style="font-size:11px;">{{ $video->purposeLabel() }}</span>
                    </h4>

                    <div class="input-group input-group-sm" style="margin-bottom:8px; max-width:560px;">
                        <span class="input-group-addon"><i class="fa fa-globe"></i> Public link</span>
                        <input type="text" class="form-control" readonly value="{{ $video->shareUrl() }}" onclick="this.select()">
                        <span class="input-group-btn">
                            <button type="button" class="btn btn-success copy-link" data-link="{{ $video->shareUrl() }}"><i class="fa fa-copy"></i> Copy</button>
                            <a class="btn btn-default" href="{{ $video->shareUrl() }}" target="_blank" rel="noopener"><i class="fa fa-external-link-alt"></i> Open</a>
                        </span>
                    </div>

                    @if($video->youtube_url)
                        <p style="margin-bottom:6px;"><i class="fab fa-youtube text-red"></i>
                            <a href="{{ $video->youtube_url }}" target="_blank" rel="noopener">{{ $video->youtube_url }}</a>
                            <button type="button" class="btn btn-xs btn-default copy-link" data-link="{{ $video->youtube_url }}"><i class="fa fa-copy"></i> Copy link</button>
                        </p>
                    @endif
                    @if($video->fileUrl())
                        <p style="margin-bottom:6px;"><i class="fa fa-file-video"></i>
                            {{ $video->original_name ?: $video->file_name }} <small class="text-muted">{{ $video->humanSize() }}</small>
                            <button type="button" class="btn btn-xs btn-default copy-link" data-link="{{ $video->fileUrl() }}"><i class="fa fa-copy"></i> Copy file link</button>
                            <a class="btn btn-xs btn-default" href="{{ $video->fileUrl() }}" download="{{ $video->original_name ?: $video->file_name }}"><i class="fa fa-download"></i> Download</a>
                        </p>
                        @if($video->youtubeId())
                            <details style="margin-bottom:6px;"><summary class="text-muted" style="cursor:pointer;">Play uploaded file</summary>
                                <video src="{{ $video->fileUrl() }}" controls preload="none" style="width:100%; max-height:320px; background:#000; margin-top:6px;"></video>
                            </details>
                        @endif
                    @endif

                    @if($video->notes)
                        <div style="background:#f9f9f9; border-left:3px solid #3c8dbc; padding:8px 10px; white-space:pre-wrap; font-size:13px;">{{ $video->notes }}</div>
                        <button type="button" class="btn btn-xs btn-default copy-link" style="margin-top:6px;" data-link="{{ $video->notes }}"><i class="fa fa-copy"></i> Copy text</button>
                    @endif

                    <p class="text-muted" style="margin:8px 0 0; font-size:12px;">
                        Added {{ optional($video->created_at)->format('d M Y H:i') }}
                        @if($video->updated_at && $video->updated_at != $video->created_at) · updated {{ $video->updated_at->format('d M Y H:i') }} @endif
                    </p>
                    <div style="margin-top:8px;">
                        <a class="btn btn-xs btn-primary" href="{{ route('app-videos.edit', $video->id) }}"><i class="fa fa-edit"></i> Edit</a>
                        <form method="POST" action="{{ route('app-videos.destroy', $video->id) }}" style="display:inline;"
                              onsubmit="return confirm('Delete “{{ addslashes($video->title) }}”{{ $video->file_name ? ' and its uploaded file' : '' }}? This cannot be undone.');">
                            @csrf @method('DELETE')
                            <button class="btn btn-xs btn-danger"><i class="fa fa-trash"></i> Delete</button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <p class="text-center text-muted" style="padding:30px;">
                No videos yet. <a href="{{ route('app-videos.create', ['purpose' => 'fgs_location']) }}">Add the Foreground service (location) video</a>
                or <a href="{{ route('app-videos.create', ['purpose' => 'full_screen_intent']) }}">the Full-screen intent one</a>.
            </p>
        @endforelse
    @endcomponent
</section>
@endsection

@section('javascript')
<script>
    $(document).on('click', '.copy-link', function () {
        var btn = $(this), text = btn.attr('data-link');
        var done = function () { var old = btn.html(); btn.html('<i class="fa fa-check"></i> Copied'); setTimeout(function () { btn.html(old); }, 1500); };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else {
            var t = $('<textarea>').val(text).css({position: 'fixed', opacity: 0}).appendTo('body');
            t[0].select(); document.execCommand('copy'); t.remove(); done();
        }
    });
</script>
@endsection
