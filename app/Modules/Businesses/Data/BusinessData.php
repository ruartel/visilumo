<?php

namespace App\Modules\Businesses\Data;

use App\Enums\BusinessStatus;

final readonly class BusinessData
{
    public function __construct(
        public string $name,
        public ?string $category = null,
        public ?string $description = null,
        public ?string $websiteUrl = null,
        public ?string $phone = null,
        public ?string $email = null,
        public string $locale = 'he',
        public BusinessStatus $status = BusinessStatus::Active,
        public ?LocationData $primaryLocation = null,
    ) {}

    /** @param array<string, mixed> $validated */
    public static function fromArray(array $validated): self
    {
        return new self(
            name: $validated['name'],
            category: $validated['category'] ?? null,
            description: $validated['description'] ?? null,
            websiteUrl: $validated['website_url'] ?? null,
            phone: $validated['phone'] ?? null,
            email: $validated['email'] ?? null,
            locale: $validated['locale'] ?? app()->getLocale(),
            status: isset($validated['status']) ? BusinessStatus::from($validated['status']) : BusinessStatus::Active,
            primaryLocation: ! empty($validated['city'])
                ? new LocationData(city: $validated['city'], addressLine: $validated['address_line'] ?? null)
                : null,
        );
    }

    /** @return array<string, mixed> */
    public function attributes(): array
    {
        return [
            'name' => $this->name,
            'category' => $this->category,
            'description' => $this->description,
            'website_url' => $this->websiteUrl,
            'phone' => $this->phone,
            'email' => $this->email,
            'locale' => $this->locale,
            'status' => $this->status,
        ];
    }
}
