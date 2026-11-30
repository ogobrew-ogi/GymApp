<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The gym's contact details (Info tab). There is only ever one row.
 *
 * @property ?string $address
 * @property ?string $maps_url
 * @property ?string $phone
 */
final class GymInfo extends Model
{
    protected $table = 'gym_info';

    protected $fillable = ['address', 'maps_url', 'phone'];

    public static function current(): self
    {
        return self::query()->firstOrCreate(['id' => 1]);
    }

    /**
     * The admin's map link, or a Google Maps search for the address.
     */
    public function mapsLink(): ?string
    {
        if (filled($this->maps_url)) {
            return $this->maps_url;
        }

        return filled($this->address)
            ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($this->address)
            : null;
    }

    public function phoneLink(): ?string
    {
        return filled($this->phone) ? 'tel:'.preg_replace('/[^0-9+]/', '', $this->phone) : null;
    }

    public function isEmpty(): bool
    {
        return blank($this->address) && blank($this->maps_url) && blank($this->phone);
    }
}
