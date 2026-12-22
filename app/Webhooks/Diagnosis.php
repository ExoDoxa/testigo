<?php

namespace App\Webhooks;

enum Diagnosis: string
{
    case BadSignature = 'bad_signature';
    case BrokenJson = 'broken_json';
    case MissingField = 'missing_field';
    case WrongType = 'wrong_type';
    case Duplicate = 'duplicate';
    case DestinationDown = 'destination_down';
    case DestinationRejected = 'destination_rejected';

    /** What the sender gets back. A failure at the destination is ours to handle, so the sender still gets a 202. */
    public function httpStatus(): int
    {
        return match ($this) {
            self::BadSignature => 401,
            self::BrokenJson => 400,
            self::MissingField, self::WrongType => 422,
            self::Duplicate => 200,
            self::DestinationDown, self::DestinationRejected => 202,
        };
    }

    /** Which leg of the trip broke: between the sender and us, or between us and the destination. */
    public function leg(): string
    {
        return match ($this) {
            self::DestinationDown, self::DestinationRejected => 'destination',
            default => 'sender',
        };
    }

    /** @return list<self> */
    public static function onLeg(string $leg): array
    {
        return array_values(array_filter(self::cases(), fn (self $case) => $case->leg() === $leg));
    }
}
