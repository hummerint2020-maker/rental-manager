<?php

declare(strict_types=1);

namespace RentalManager\Modules\Expenses\Domain;

/** The fixed list of expense categories (DOMAIN §14). Utility bills become utility charges when billed on. */
enum ExpenseCategory: string
{
    case Maintenance = 'maintenance';
    case Electricity = 'electricity';
    case Water = 'water';
    case Gas = 'gas';
    case Internet = 'internet';
    case Cleaning = 'cleaning';
    case BuildingFees = 'building_fees';
    case Taxes = 'taxes';
    case Insurance = 'insurance';
    case Furnishing = 'furnishing';
    case Commission = 'commission';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $category): string => $category->value, self::cases());
    }

    /** The Billing charge type an expense of this category becomes when the renter pays it. */
    public function chargeType(): string
    {
        return match ($this) {
            self::Electricity, self::Water, self::Gas, self::Internet => 'utility',
            default => 'maintenance',
        };
    }
}
