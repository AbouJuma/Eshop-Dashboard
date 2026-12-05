<?php

namespace App\Services;

use App\Models\Car;

/**
 * A new car is refused when its plate number, chassis number or owner phone already belongs to a
 * car of the business. Compared loosely: "T 123 ABC" = "t123abc", "0712 345 678" = "+255712345678".
 * Used by the portal and the mobile admin API.
 */
class CarDuplicates
{
    public static function plateKey(?string $plate): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $plate));
    }

    /** Plate as saved: upper case, single spaces. */
    public static function cleanPlate(?string $plate): string
    {
        return trim(preg_replace('/\s+/', ' ', strtoupper((string) $plate)));
    }

    /**
     * Field => message for every detail that already belongs to another car (empty = fine).
     */
    public static function check(int $businessId, ?string $plate, ?string $chassis = null, ?string $phone = null): array
    {
        $cars = Car::where('business_id', $businessId)
            ->get(['id', 'car_plate_number', 'car_chassis_number', 'owner_name', 'owner_phone']);
        $errors = [];

        $plateKey = self::plateKey($plate);
        if ($plateKey !== '' && ($car = $cars->first(fn ($c) => self::plateKey($c->car_plate_number) === $plateKey))) {
            $errors['car_plate_number'] = 'A vehicle with plate number "'.$car->car_plate_number.'" already exists. Select it as an existing vehicle instead.';
        }

        $chassisKey = self::plateKey($chassis);
        if ($chassisKey !== '' && ($car = $cars->first(fn ($c) => self::plateKey($c->car_chassis_number) === $chassisKey))) {
            $errors['car_chassis_number'] = 'A vehicle with chassis number "'.$car->car_chassis_number.'" already exists ('.$car->car_plate_number.').';
        }

        $phoneKey = ServiceThankYou::phone($phone);
        if ($phoneKey && ($car = $cars->first(fn ($c) => ServiceThankYou::phone($c->owner_phone) === $phoneKey))) {
            $errors['owner_phone'] = 'The phone number '.$phone.' is already used for '.$car->car_plate_number
                .($car->owner_name ? ' ('.$car->owner_name.')' : '').'. Select that vehicle instead.';
        }

        return $errors;
    }
}
