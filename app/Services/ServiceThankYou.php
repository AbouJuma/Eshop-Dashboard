<?php

namespace App\Services;

use App\Http\Integration\Beem\BeemSMSController;
use App\Models\CarMaintenance;

/**
 * "Thank you" SMS to the car owner after a service: the next service (or the mileage it was done
 * at) and the app download link (one page with the QR code, Android and iPhone).
 * Always ONE SMS: at most 160 plain (GSM-7) characters, so Beem charges a single message.
 * The mobile app builds the same text on the phone (lib/app/data/thank_you_message.dart).
 */
class ServiceThankYou
{
    /** One SMS (GSM-7). */
    public const MAX_LENGTH = 160;

    /** Accented letters written plainly (the same table is in the app). */
    private const PLAIN = [
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e',
        'ê' => 'e', 'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n', 'ò' => 'o', 'ó' => 'o',
        'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y',
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'Ç' => 'C', 'È' => 'E', 'É' => 'E',
        'Ê' => 'E', 'Ë' => 'E', 'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ñ' => 'N', 'Ò' => 'O', 'Ó' => 'O',
        'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ý' => 'Y',
    ];

    public static function link(): string
    {
        return (string) (config('services.app_links.download') ?: 'https://apis.dadisonestop.com/app-download');
    }

    public static function message(CarMaintenance $record): string
    {
        $car = $record->car;
        $name = substr(preg_replace('/[^A-Za-z\'-]/', '', strtr(explode(' ', trim((string) ($car->owner_name ?? '')))[0] ?? '', self::PLAIN)), 0, 15);
        $plate = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9 -]/', '', strtoupper(strtr((string) ($car->car_plate_number ?? ''), self::PLAIN)))));
        // written the usual way: "T823 DEP", not "T 823 DEP"
        $plate = preg_replace('/^T (?=\d)/', 'T', $plate);
        $link = self::link();

        $km = fn ($v) => number_format((int) $v).'km';
        $day = fn ($d) => $d ? $d->format('d M Y') : null;

        // what to say about the next visit, longest first
        $nexts = [];
        if ($record->hasNextService()) {
            $k = $record->next_service_kilometer ? $km($record->next_service_kilometer) : null;
            $d = $day($record->next_service_date);
            if ($k && $d) {
                $nexts[] = "Next service: {$k} or {$d}";
            }
            $nexts[] = 'Next service: '.($k ?: $d);
        } elseif ($record->serviced_kilometer) {
            $nexts[] = 'Serviced at '.$km($record->serviced_kilometer);
        } else {
            $nexts[] = 'Serviced on '.$day($record->service_date);
        }

        $hi = $name !== '' ? "Hi {$name}, thanks" : 'Thanks';
        $for = $plate !== '' ? " for servicing {$plate}" : ' for servicing with us';
        foreach ($nexts as $next) {
            foreach ([
                "{$hi}{$for} at Dadi's Onestop. {$next}. Service history & shop in our app: {$link}",
                "{$hi}{$for} at Dadi's Onestop. {$next}. Get our app: {$link}",
                "Thanks{$for} at Dadi's Onestop. {$next}. App: {$link}",
            ] as $text) {
                if (self::smsLength($text) <= self::MAX_LENGTH) {
                    return $text;
                }
            }
        }

        return "Dadi's Onestop: {$nexts[count($nexts) - 1]}. App: {$link}";
    }

    /**
     * Length in GSM-7 characters (^{}\[~]| count twice), or null when the text has characters
     * a plain SMS cannot carry (emoji, curly quotes...), which would make it 70-character Unicode.
     */
    public static function smsLength(string $text): ?int
    {
        $basic = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
        $length = 0;
        foreach (mb_str_split($text) as $ch) {
            if (mb_strpos('^{}\\[~]|€', $ch) !== false) {
                $length += 2;
            } elseif (mb_strpos($basic, $ch) !== false) {
                $length += 1;
            } else {
                return null;
            }
        }

        return $length;
    }

    /** Tanzanian number in the 255XXXXXXXXX form Beem expects, or null when it is not a phone number. */
    public static function phone(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            $digits = '255'.substr($digits, 1);
        } elseif (strlen($digits) === 9) {
            $digits = '255'.$digits;
        }

        return preg_match('/^\d{11,15}$/', $digits) ? $digits : null;
    }

    /**
     * Sends the message (the default one when $message is empty).
     * Returns [ok, user-facing message].
     */
    public static function send(CarMaintenance $record, ?string $message = null): array
    {
        $phone = self::phone(optional($record->car)->owner_phone);
        if (! $phone) {
            return [false, 'This car has no valid owner phone number. Add it to the car first.'];
        }
        $text = trim((string) $message) !== '' ? trim(str_replace(["\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}"], ["'", "'", '"', '"'], $message)) : self::message($record);
        $length = self::smsLength($text);
        if ($length === null) {
            return [false, 'Use plain letters only (no emoji or special symbols), so it goes as one SMS.'];
        }
        if ($length > self::MAX_LENGTH) {
            return [false, 'The message is too long for one SMS ('.$length.'/'.self::MAX_LENGTH.' characters).'];
        }
        if (! BeemSMSController::deliver($phone, $text)) {
            return [false, 'The SMS could not be sent right now. Please try again later.'];
        }
        $record->forceFill(['thanked_at' => now()])->save();

        return [true, 'Thank-you SMS sent to '.$phone.'.'];
    }

    /**
     * Sent by itself after a service is saved (portal or app), once, after the reply went out.
     * Skipped when switched off (SERVICE_THANK_YOU_AUTO=false) or the car has no valid phone.
     */
    public static function sendAfterSave(CarMaintenance $record): void
    {
        if (! config('services.thank_you.auto', true) || $record->thanked_at || ! self::phone(optional($record->car)->owner_phone)) {
            return;
        }
        $id = $record->id;
        dispatch(function () use ($id) {
            $fresh = CarMaintenance::with('car')->find($id);
            if ($fresh && ! $fresh->thanked_at) {
                try {
                    self::send($fresh);
                } catch (\Throwable $e) {
                    \Log::warning('Thank-you SMS failed for service '.$id.': '.$e->getMessage());
                }
            }
        })->afterResponse();
    }
}
