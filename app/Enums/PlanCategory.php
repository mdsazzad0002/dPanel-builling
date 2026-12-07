<?php

namespace App\Enums;

/**
 * The section a plan is shown in on the home page, in this order. Every plan is still a dPanel
 * package: the category only groups plans for visitors.
 */
enum PlanCategory: string
{
    case Shared = 'shared';
    case Business = 'business';
    case Reseller = 'reseller';
    case WordPress = 'wordpress';
    case Vps = 'vps';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Shared => __('Web hosting'),
            self::WordPress => __('WordPress hosting'),
            self::Business => __('Business hosting'),
            self::Reseller => __('Reseller hosting'),
            self::Vps => __('VPS hosting'),
            self::Email => __('Email hosting'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Shared => __('Everything a personal site or blog needs.'),
            self::WordPress => __('Tuned for WordPress sites and shops.'),
            self::Business => __('More room and power for growing companies.'),
            self::Reseller => __('Host your own customers under your name.'),
            self::Vps => __('Your own resources for heavy websites and apps.'),
            self::Email => __('Professional email on your own domain.'),
        };
    }

    /** @return array{value: string, label: string, description: string} */
    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label(), 'description' => $this->description()];
    }
}
