<?php

namespace App\Enums;

enum ExtractRequestStatus: string
{
    case InProgress = 'partial';
    case Success = 'success';
    case PartialSuccess = 'partial_success';
    case Failed = 'failed';
    case DeliveryFailed = 'delivery_failed';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'In progress',
            self::Success => 'Success',
            self::PartialSuccess => 'Partial success',
            self::Failed => 'Processing failed',
            self::DeliveryFailed => 'Delivery failed',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
