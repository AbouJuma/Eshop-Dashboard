<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A video kept for app store reviews (Google Play / App Store declarations).
 */
class AppVideo extends Model
{
    public const DIR = 'uploads/app_videos';

    public const EXTENSIONS = ['mp4', 'mov', 'm4v', 'webm', '3gp', 'mkv'];

    /** purpose => [label, declaration text to start from] */
    public const PURPOSES = [
        'fgs_location' => [
            'Google Play: Foreground service (location)',
            'A driver whose car broke down asks for roadside help in the app. When a mechanic taps "Accept job", the mechanic\'s app starts sharing its live location so the stranded customer can see on the map where help is and when it will arrive, while the mechanic drives there ("Start trip to customer"). This must continue while the screen is locked or the mechanic uses another app (e.g. a phone call or navigation), so it runs as a location foreground service with a visible "Sharing your location" notification. Sharing stops automatically when the mechanic taps "I\'ve arrived", or if the job is cancelled. Location is only sent to our server for this active job and is not used for any other purpose.',
        ],
        'full_screen_intent' => [
            'Google Play: Full-screen intent',
            'D-WORLD lets customers and our service team make video calls to each other. When a call comes in, the app shows a full-screen incoming-call screen so the user can answer or decline it, like a phone call. Our staff also receive urgent roadside-assistance requests as a full-screen alert so a stranded driver gets help quickly. Full-screen notifications are used only for these two cases.',
        ],
        'store_preview' => ['Store listing / promo video', ''],
        'other' => ['Other', ''],
    ];

    protected $guarded = ['id'];

    protected static function booted()
    {
        // every video gets a hard-to-guess code for its public watch page
        static::creating(function (AppVideo $v) {
            if (! $v->share_code) {
                do {
                    $code = \Illuminate\Support\Str::random(12);
                } while (static::where('share_code', $code)->exists());
                $v->share_code = $code;
            }
        });
    }

    /** Public page anyone can open (no login): plays the video straight away. */
    public function shareUrl(): string
    {
        return route('videos.watch', $this->share_code);
    }

    /** Embed address for a YouTube link, or null. */
    public function youtubeEmbed(bool $autoplay = false): ?string
    {
        $id = $this->youtubeId();

        return $id ? 'https://www.youtube-nocookie.com/embed/'.$id.'?rel=0&playsinline=1'.($autoplay ? '&autoplay=1&mute=1' : '') : null;
    }

    /** MIME type for the <video> tag. */
    public function fileMime(): string
    {
        $ext = strtolower(pathinfo((string) $this->file_name, PATHINFO_EXTENSION));

        return ['mov' => 'video/quicktime', 'webm' => 'video/webm', '3gp' => 'video/3gpp', 'mkv' => 'video/x-matroska'][$ext] ?? 'video/mp4';
    }

    public function purposeLabel(): string
    {
        return self::PURPOSES[$this->purpose][0] ?? ucfirst((string) $this->purpose);
    }

    public function fileUrl(): ?string
    {
        return $this->file_name ? asset(self::DIR.'/'.$this->file_name) : null;
    }

    public function filePath(): ?string
    {
        return $this->file_name ? public_path(self::DIR.'/'.$this->file_name) : null;
    }

    /** YouTube video id from watch, youtu.be, shorts or embed links. */
    public function youtubeId(): ?string
    {
        if (! $this->youtube_url) {
            return null;
        }
        if (preg_match('~(?:youtu\.be/|youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/|live/))([A-Za-z0-9_-]{11})~', $this->youtube_url, $m)) {
            return $m[1];
        }

        return null;
    }

    public function humanSize(): string
    {
        $b = (int) $this->file_size;
        if ($b <= 0) {
            return '';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = min((int) floor(log($b, 1024)), 3);

        return round($b / (1024 ** $i), $i > 1 ? 1 : 0).' '.$units[$i];
    }
}
