@extends('layouts.app')
@php($isEdit = $video->exists)
@section('title', $isEdit ? 'Edit App Store Video' : 'Add App Store Video')

@section('content')
<section class="content-header">
    <h1>{{ $isEdit ? 'Edit video' : 'Add video' }} <small>App Store Videos</small></h1>
</section>

<section class="content">
    <form method="POST" id="video-form" action="{{ $isEdit ? route('app-videos.update', $video->id) : route('app-videos.store') }}" autocomplete="off">
        @csrf
        @if($isEdit) @method('PUT') @endif
        <input type="hidden" name="file_name" id="file_name" value="{{ old('file_name') }}">
        <input type="hidden" name="original_name" id="original_name" value="{{ old('original_name') }}">

        @component('components.widget', ['class' => 'box-primary'])
            @if($errors->any())
                <div class="alert alert-danger">
                    <ul style="margin:0">
                        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                </div>
            @endif

            <div class="row">
                <div class="col-md-6 form-group">
                    <label>What is it for? *</label>
                    <select name="purpose" id="purpose" class="form-control" required>
                        @foreach(\App\Models\AppVideo::PURPOSES as $key => [$label, $text])
                            <option value="{{ $key }}" data-text="{{ $text }}" @selected(old('purpose', $video->purpose) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6 form-group">
                    <label>Title *</label>
                    <input type="text" name="title" id="title" class="form-control" required maxlength="255"
                           placeholder="D-WORLD – live location sharing during roadside trip"
                           value="{{ old('title', $video->title) }}">
                </div>

                <div class="col-md-12 form-group">
                    <label>Video link <small class="text-muted">(YouTube set to <strong>Unlisted</strong> is best for Google; a Google Drive link also works)</small></label>
                    <input type="url" name="youtube_url" class="form-control" maxlength="500"
                           placeholder="https://youtu.be/…" value="{{ old('youtube_url', $video->youtube_url) }}">
                </div>

                <div class="col-md-12 form-group">
                    <label>Video file <small class="text-muted">(optional: keeps a copy here; mp4, mov, webm… up to {{ round($maxBytes / 1048576) }} MB)</small></label>
                    @if($video->file_name)
                        <p id="current-file">
                            <i class="fa fa-file-video"></i> {{ $video->original_name ?: $video->file_name }}
                            <small class="text-muted">{{ $video->humanSize() }}</small>
                            · <a href="{{ $video->fileUrl() }}" target="_blank" rel="noopener">open</a>
                            <label style="font-weight:normal; margin-left:12px;">
                                <input type="checkbox" name="remove_file" value="1" @checked(old('remove_file'))> Remove this file
                            </label>
                        </p>
                    @endif
                    <input type="file" id="video-file" accept="video/*,.mp4,.mov,.m4v,.webm,.3gp,.mkv" class="form-control">
                    <div id="upload-box" style="display:none; margin-top:8px;">
                        <div class="progress" style="margin-bottom:4px;">
                            <div id="upload-bar" class="progress-bar progress-bar-striped active" style="width:0%; min-width:2em;">0%</div>
                        </div>
                        <small id="upload-status" class="text-muted"></small>
                    </div>
                    @if($video->file_name)
                        <small class="text-muted">Choosing a new file replaces the current one when you save.</small>
                    @endif
                </div>

                <div class="col-md-12 form-group">
                    <label>Declaration text / notes <small class="text-muted">(what you wrote to Google, so you can reuse it)</small></label>
                    <textarea name="notes" id="notes" class="form-control" rows="7" maxlength="5000">{{ old('notes', $video->notes) }}</textarea>
                </div>
            </div>

            <button type="submit" id="save-btn" class="btn btn-primary"><i class="fa fa-save"></i> Save</button>
            <a href="{{ route('app-videos.index') }}" class="btn btn-default">Cancel</a>
        @endcomponent
    </form>
</section>
@endsection

@section('javascript')
<script>
(function () {
    var CHUNK = {{ (int) $chunkBytes }}, MAX = {{ (int) $maxBytes }};
    var exts = @json(\App\Models\AppVideo::EXTENSIONS);
    var uploading = false;

    // the declaration text follows the purpose unless it was typed by hand
    var presets = $('#purpose option').map(function () { return $(this).attr('data-text'); }).get();
    $('#purpose').on('change', function () {
        var notes = $('#notes'), cur = $.trim(notes.val());
        if (cur === '' || presets.indexOf(cur) !== -1) notes.val($(this).find(':selected').attr('data-text'));
    });

    function status(text, cls) {
        $('#upload-status').attr('class', cls || 'text-muted').text(text);
    }
    function bar(p) {
        $('#upload-bar').css('width', p + '%').text(p + '%');
    }
    function mb(b) { return (b / 1048576).toFixed(1) + ' MB'; }

    function sendPiece(file, id, offset, tries) {
        var fd = new FormData();
        fd.append('_token', $('meta[name="csrf-token"]').attr('content'));
        fd.append('upload_id', id);
        fd.append('offset', offset);
        fd.append('total', file.size);
        fd.append('name', file.name);
        fd.append('chunk', file.slice(offset, offset + CHUNK), file.name);

        return $.ajax({url: @json(route('app-videos.chunk')), method: 'POST', data: fd, processData: false, contentType: false, timeout: 120000})
            .then(function (res) {
                var got = res.received || 0;
                bar(Math.floor(got * 100 / file.size));
                status('Uploading… ' + mb(got) + ' of ' + mb(file.size));
                if (res.file_name) return res;
                return sendPiece(file, id, got, 0);
            }, function (xhr) {
                if (xhr.status === 409 && xhr.responseJSON) {       // server has a different amount: carry on from there
                    return sendPiece(file, id, xhr.responseJSON.received || 0, tries + 1);
                }
                if (xhr.status !== 422 && tries < 5) {              // network hiccup: wait and resend this piece
                    status('Connection problem, retrying…', 'text-warning');
                    return $.Deferred(function (d) { setTimeout(d.resolve, 2000 * (tries + 1)); }).promise()
                        .then(function () { return sendPiece(file, id, offset, tries + 1); });
                }
                var msg = (xhr.responseJSON && (xhr.responseJSON.message || '')) || ('Upload failed (' + xhr.status + ')');
                return $.Deferred().reject(msg).promise();
            });
    }

    $('#video-file').on('change', function () {
        var file = this.files[0];
        $('#file_name, #original_name').val('');
        if (!file) return;
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (exts.indexOf(ext) === -1) { $('#upload-box').show(); status('Please choose a video file (' + exts.join(', ') + ').', 'text-danger'); this.value = ''; return; }
        if (file.size > MAX) { $('#upload-box').show(); status('This video is ' + mb(file.size) + '. The most is ' + mb(MAX) + '.', 'text-danger'); this.value = ''; return; }
        if (!$.trim($('#title').val())) $('#title').val(file.name.replace(/\.[^.]+$/, ''));

        var id = (Date.now().toString(36) + '-' + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2)).slice(0, 40);
        uploading = true;
        $('#save-btn').prop('disabled', true);
        $('#video-file').prop('disabled', true);
        $('#upload-box').show(); bar(0); status('Starting upload…');

        sendPiece(file, id, 0, 0).then(function (res) {
            $('#file_name').val(res.file_name);
            $('#original_name').val(file.name);
            bar(100);
            $('#upload-bar').removeClass('active').addClass('progress-bar-success');
            status('Uploaded ' + mb(file.size) + '. Click Save to keep it.', 'text-success');
        }, function (msg) {
            $('#upload-bar').removeClass('active').addClass('progress-bar-danger');
            status(msg + ' Choose the file again to retry.', 'text-danger');
            $('#video-file').val('');
        }).always(function () {
            uploading = false;
            $('#save-btn').prop('disabled', false);
            $('#video-file').prop('disabled', false);
        });
    });

    $('#video-form').on('submit', function (e) {
        if (uploading) { e.preventDefault(); alert('Please wait for the video to finish uploading.'); }
    });
    window.addEventListener('beforeunload', function (e) { if (uploading) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>
@endsection
