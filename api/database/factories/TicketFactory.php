<?php

namespace Database\Factories;

use App\Domain\Ticket\TicketChannel;
use App\Domain\Ticket\TicketPriority;
use App\Domain\Ticket\TicketStatus;
use App\Models\Customer;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tickets de test. N'utilise PAS les Actions : sert à préparer un état (file, statut donné).
 *
 * @extends Factory<Ticket>
 */
class TicketFactory extends Factory
{
    protected $model = Ticket::class;

    private static int $sequence = 0;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'reference' => sprintf('TST-%d-%06d', now()->year, ++self::$sequence),
            'customer_id' => Customer::factory()->withPhone(),
            'category_id' => TicketCategory::factory(),
            'team_id' => Team::factory(),
            'created_by' => User::factory(),
            'channel' => TicketChannel::Phone,
            'priority' => TicketPriority::Normal,
            'status' => TicketStatus::New,
            'subject' => fake()->sentence(6),
            'description' => fake()->paragraph(),
            'status_changed_at' => now(),
        ];
    }

    public function inStatus(TicketStatus $status): static
    {
        return $this->state(fn () => [
            'status' => $status,
            'resolved_at' => in_array($status, [TicketStatus::Resolved, TicketStatus::Closed], true) ? now() : null,
            'closed_at' => $status === TicketStatus::Closed ? now() : null,
        ]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn () => ['assignee_id' => $user->id, 'status' => TicketStatus::Assigned]);
    }
}
