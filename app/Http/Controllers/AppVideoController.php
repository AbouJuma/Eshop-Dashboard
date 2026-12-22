<?php

namespace App\Http\Controllers;

use App\Models\AppVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Portal page (Settings > App Store Videos) that keeps the videos used for app
 * store reviews: a YouTube / Drive link and/or the uploaded file, plus the
 * declaration text. Files are uploaded in small pieces (see chunk()) so the
 * host's PHP upload limit does not block long phone recordings.
 */
class AppVideoController extends Controller
{
    /** Largest video accepted (bytes). */
    private const MAX_BYTES = 1024 * 1024 * 1024; // 1 GB

    /** Each piece the browser sends; kept below common shared-hosting limits. */
    public const CHUNK_BYTES = 4 * 1024 * 1024;

    public function index()
    {
        $this->authorizeAccess();
        $videos = AppVideo::where('business_id', $this->businessId())->orderByDesc('id')->get();
        $this->cleanUnsavedUploads();

        return view('app_videos.index', compact('videos'));
    }

    /**
     * Public watch page (no login): /videos/{code}. Plays the uploaded file, or the
     * YouTube video when there is no file. Only the title and the video are shown;
     * the declaration notes stay in the portal.
     */
    public function watch(string $code)
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{12}$/', $code), 404);
        $video = AppVideo::where('share_code', $code)->firstOrFail();
        $business = \App\Business::find($video->business_id);
        $linkOnly = ! $video->fileUrl() && ! $video->youtubeId();

        // a link we cannot play here (e.g. Google Drive): go straight to it
        if ($linkOnly && $video->youtube_url) {
            return redirect()->away($video->youtube_url);
        }

        return response()
            ->view('app_videos.watch', ['video' => $video, 'businessName' => optional($business)->name])
            ->header('Cache-Control', 'public, max-age=300');
    }

    public function create()
    {
        $this->authorizeAccess();
        $video = new AppVideo(['purpose' => request('purpose', 'fgs_location')]);
        $video->notes = AppVideo::PURPOSES[$video->purpose][1] ?? '';

        return view('app_videos.form', ['video' => $video, 'chunkBytes' => self::CHUNK_BYTES, 'maxBytes' => self::MAX_BYTES]);
    }

    public function store(Request $request)
    {
        $this->authorizeAccess();
        $data = $this->validated($request);

        $video = new AppVideo(['business_id' => $this->businessId(), 'created_by' => auth()->id()]);
        $this->fill($video, $data);
        $video->save();

        return redirect()->route('app-videos.index')
            ->with('status', ['success' => 1, 'msg' => "“{$video->title}” saved."]);
    }

    public function edit($id)
    {
        $this->authorizeAccess();

        return view('app_videos.form', ['video' => $this->find($id), 'chunkBytes' => self::CHUNK_BYTES, 'maxBytes' => self::MAX_BYTES]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAccess();
        $video = $this->find($id);
        $data = $this->validated($request, $video);
        $this->fill($video, $data);
        $video->save();

        return redirect()->route('app-videos.index')
            ->with('status', ['success' => 1, 'msg' => "“{$video->title}” updated."]);
    }

    public function destroy($id)
    {
        $this->authorizeAccess();
        $video = $this->find($id);
        $this->deleteFile($video->file_name);
        $video->delete();

        return redirect()->route('app-videos.index')
            ->with('status', ['success' => 1, 'msg' => "“{$video->title}” deleted."]);
    }

    /**
     * One piece of a video upload. The browser sends the file in order; each piece
     * says where it starts (offset). A piece that does not follow on from what the
     * server has gets 409 with the size received so far, so the browser can resume.
     * The last piece moves the file into public/uploads/app_videos and returns its name.
     */
    public function chunk(Request $request)
    {
        $this->authorizeAccess();
        $request->validate([
            'upload_id' => ['required', 'regex:/^[A-Za-z0-9-]{16,64}$/'],
            'offset' => 'required|integer|min:0',
            'total' => 'required|integer|min:1|max:'.self::MAX_BYTES,
            'name' => 'required|string|max:200',
            'chunk' => 'required|file|max:'.(int) ceil(self::CHUNK_BYTES / 1024 + 64),
        ]);

        $ext = strtolower(pathinfo($request->input('name'), PATHINFO_EXTENSION));
        if (! in_array($ext, AppVideo::EXTENSIONS, true)) {
            return response()->json(['message' => 'Only video files ('.implode(', ', AppVideo::EXTENSIONS).') can be uploaded.'], 422);
        }

        $dir = storage_path('app/app_video_chunks');
        File::ensureDirectoryExists($dir);
        $this->cleanOldParts($dir);

        $part = $dir.'/'.$this->businessId().'-'.$request->input('upload_id').'.part';
        $offset = (int) $request->input('offset');
        $total = (int) $request->input('total');
        $have = is_file($part) ? filesize($part) : 0;

        if ($offset === 0 && $have > 0) {
            @unlink($part); // a new upload with the same id starts over
            $have = 0;
        }
        if ($offset !== $have) {
            return response()->json(['message' => 'Out of order', 'received' => $have], 409);
        }

        $in = fopen($request->file('chunk')->getRealPath(), 'rb');
        $out = fopen($part, 'ab');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        clearstatcache(true, $part);
        $have = filesize($part);

        if ($have > $total) {
            @unlink($part);

            return response()->json(['message' => 'The upload was larger than announced. Please try again.'], 422);
        }
        if ($have < $total) {
            return response()->json(['received' => $have]);
        }

        // complete: check it really is a video, then publish it under a random name
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($part) ?: '';
        if (! Str::startsWith($mime, 'video/') && ! in_array($mime, ['application/mp4', 'application/octet-stream'], true)) {
            @unlink($part);

            return response()->json(['message' => "This file is not a video ($mime)."], 422);
        }

        $publicDir = public_path(AppVideo::DIR);
        File::ensureDirectoryExists($publicDir);
        $fileName = Str::random(32).'.'.$ext;
        if (! @rename($part, $publicDir.'/'.$fileName)) {
            @unlink($part);

            return response()->json(['message' => 'Could not save the video on the server.'], 500);
        }

        return response()->json([
            'received' => $have,
            'file_name' => $fileName,
            'url' => asset(AppVideo::DIR.'/'.$fileName),
        ]);
    }

    private function validated(Request $request, ?AppVideo $video = null): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'purpose' => ['required', Rule::in(array_keys(AppVideo::PURPOSES))],
            'youtube_url' => 'nullable|url|max:500',
            'notes' => 'nullable|string|max:5000',
            'file_name' => ['nullable', 'regex:/^[A-Za-z0-9]{32}\.[a-z0-9]{2,4}$/'],
            'original_name' => 'nullable|string|max:255',
            'remove_file' => 'nullable|boolean',
        ]);

        // a newly uploaded file must exist and not belong to another video
        if (! empty($data['file_name']) && $data['file_name'] !== optional($video)->file_name) {
            $taken = AppVideo::where('file_name', $data['file_name'])->exists();
            if ($taken || ! is_file(public_path(AppVideo::DIR.'/'.$data['file_name']))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['file_name' => 'The uploaded video was not found. Please upload it again.']);
            }
        }

        $hasFile = ! empty($data['file_name']) || (optional($video)->file_name && empty($data['remove_file']));
        if (empty($data['youtube_url']) && ! $hasFile) {
            throw \Illuminate\Validation\ValidationException::withMessages(['youtube_url' => 'Add a video link, upload a video file, or both.']);
        }

        return $data;
    }

    private function fill(AppVideo $video, array $data): void
    {
        $video->title = $data['title'];
        $video->purpose = $data['purpose'];
        $video->youtube_url = $data['youtube_url'] ?? null;
        $video->notes = $data['notes'] ?? null;

        $newFile = $data['file_name'] ?? null;
        if ($newFile && $newFile !== $video->file_name) {
            $this->deleteFile($video->file_name);
            $video->file_name = $newFile;
            $video->original_name = $data['original_name'] ?? null;
            $video->file_size = @filesize(public_path(AppVideo::DIR.'/'.$newFile)) ?: null;
        } elseif (! empty($data['remove_file']) && $video->file_name) {
            $this->deleteFile($video->file_name);
            $video->file_name = $video->original_name = $video->file_size = null;
        }
    }

    private function deleteFile(?string $fileName): void
    {
        if ($fileName && preg_match('/^[A-Za-z0-9]{32}\.[a-z0-9]{2,4}$/', $fileName)) {
            @unlink(public_path(AppVideo::DIR.'/'.$fileName));
        }
    }

    /** Pieces of uploads that were never finished are removed after a day. */
    private function cleanOldParts(string $dir): void
    {
        foreach (glob($dir.'/*.part') ?: [] as $f) {
            if (filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }

    /** Videos uploaded on the form but never saved are removed after a day. */
    private function cleanUnsavedUploads(): void
    {
        $files = glob(public_path(AppVideo::DIR).'/*.*') ?: [];
        $old = array_filter($files, fn ($f) => filemtime($f) < time() - 86400
            && preg_match('/^[A-Za-z0-9]{32}\.[a-z0-9]{2,4}$/', basename($f)));
        if (! $old) {
            return;
        }
        $kept = AppVideo::whereIn('file_name', array_map('basename', $old))->pluck('file_name')->all();
        foreach ($old as $f) {
            if (! in_array(basename($f), $kept, true)) {
                @unlink($f);
            }
        }
    }

    private function find($id): AppVideo
    {
        return AppVideo::where('business_id', $this->businessId())->findOrFail($id);
    }

    private function businessId()
    {
        return request()->session()->get('user.business_id');
    }

    private function authorizeAccess(): void
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }
    }
}
