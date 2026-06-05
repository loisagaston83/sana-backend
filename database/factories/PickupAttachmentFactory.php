<?php

namespace Database\Factories;

use App\Models\Pickup;
use App\Models\PickupAttachment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PickupAttachment>
 *
 * `uuid` fillable (cliente). pickup_id se inyecta con forPickup().
 */
class PickupAttachmentFactory extends Factory
{
    protected $model = PickupAttachment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'bags_photo',
            'file_path' => 'pickups/'.fake()->uuid().'.jpg',
            'file_size' => fake()->numberBetween(50_000, 500_000),
            'mime_type' => 'image/jpeg',
            'uploaded_at' => now(),
        ];
    }

    public function forPickup(Pickup $pickup): static
    {
        return $this->state(fn (array $attributes): array => [
            'pickup_id' => $pickup->id,
        ]);
    }
}
