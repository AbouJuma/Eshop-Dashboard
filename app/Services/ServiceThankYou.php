<?php

namespace App\Services;

use App\Http\Integration\Beem\BeemSMSController;
use App\Models\CarMaintenance;

/**
 * "Thank you" SMS to the car owner after a service: the next service (or the mileage it was done
 * at) and links to download the app (service history, shop, more features).
 * The mobile app builds the same text on the phone (lib/app/data/thank_you_message.dart).
 */
class ServiceThankYou
{
    public const MAX_LENGTH = 640;

    public static function message(CarMaintenance $record): string
    {
        $car = $record->car;
        $name = trim(explode(' ', trim((string) ($car->owner_name ?? '')))[0] ?? '');
        $plate = strtoupper(trim((string) ($car->car_plate_number ?? '')));
        $what = $record->type_label.($plate !== '' ? " ({$plate})" : '');

        $lines = ['Hi '.($name !== '' ? $name : 'there').', thank you for choosing Dadi\'s One Stop for your '.$what.'.'];

        if ($record->hasNextService()) {
            $km = $record->next_service_kilometer ? number_format($record->next_service_kilometer).' km' : null;
            $date = $record->next_service_date ? $record->next_service_date->format('d M Y') : null;
            $lines[] = 'Your next service is due '.($km && $date
                ? "at {$km} or on {$date}, whichever comes first."
                : ($km ? "at {$km}." : "on {$date}."));
        } else {
            $at = $record->serviced_kilometer ? ' at '.number_format($record->serviced_kilometer).' km' : '';
            $on = $record->service_date ? ' on '.$record->service_date->format('d M Y') : '';
            $lines[] = "Serviced{$at}{$on}.";
        }

        $lines[] = 'Download our app to see your service history and buy our products:';
        $lines[] = 'Android: '.config('services.app_links.android');
        $lines[] = 'iPhone: '.config('services.app_links.ios');
        $lines[] = 'Get more features in the app!';

        return implode("\n", $lines);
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
        $text = trim((string) $message) !== '' ? trim($message) : self::message($record);
        if (mb_strlen($text) > self::MAX_LENGTH) {
            return [false, 'The message is too long (max '.self::MAX_LENGTH.' characters).'];
        }
        if (! BeemSMSController::deliver($phone, $text)) {
            return [false, 'The SMS could not be sent right now. Please try again later.'];
        }
        $record->forceFill(['thanked_at' => now()])->save();

        return [true, 'Thank-you SMS sent to '.$phone.'.'];
    }
}
