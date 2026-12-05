{{-- "Thank you" SMS to the car owner: opens the shared #thankYouModal with the message ready to edit. --}}
@php($ownerPhone = optional($record->car)->owner_phone)
<button type="button"
    class="{{ ($asButton ?? false) ? 'btn btn-sm btn-success' : 'action-btn action-btn-thanks' }} btn-thank-you"
    data-url="{{ route('car-maintenance.thank-you', $record->id) }}"
    data-phone="{{ $ownerPhone }}"
    data-plate="{{ strtoupper(optional($record->car)->car_plate_number) }}"
    data-sent="{{ optional($record->thanked_at)->format('d M Y H:i') }}"
    data-message="{{ \App\Services\ServiceThankYou::message($record) }}"
    title="{{ $record->thanked_at ? 'Thank-you SMS sent '.$record->thanked_at->format('d M Y') : 'Send thank-you SMS' }}">
    <i class="fa fas fa-sms"></i>@if($asButton ?? false) Thank-you SMS @endif
    @if($record->thanked_at && ! ($asButton ?? false))<i class="fa fas fa-check" style="font-size:.7em;margin-left:1px"></i>@endif
</button>
