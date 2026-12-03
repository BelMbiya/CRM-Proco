<?php

namespace App\Http\Requests\Tickets;

use App\Data\Tickets\CreateTicketData;
use App\Domain\Ticket\TicketChannel;
use App\Domain\Ticket\TicketPriority;
use App\Exceptions\Http\ProblemException;
use App\Models\Customer;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\Tickets\CategoryAvailability;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTicketRequest extends FormRequest
{
    /** Clé d'idempotence : UUID ou jeton opaque, 8 à 64 caractères sûrs. */
    private const IDEMPOTENCY_KEY = '/^[A-Za-z0-9_-]{8,64}$/';

    private ?Team $team = null;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Ticket::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'string', 'size:26', Rule::exists(Customer::class, 'ulid')],
            'category_id' => ['required', 'string', 'size:26', $this->activeCategory()],
            'team_id' => $this->actor()->can('route', Ticket::class)
                ? ['sometimes', 'nullable', 'string', 'size:26', Rule::exists(Team::class, 'ulid')->where('is_active', true)]
                : ['prohibited'],
            'channel' => ['required', 'string', Rule::enum(TicketChannel::class)],
            'priority' => ['required', 'string', Rule::enum(TicketPriority::class)],
            'subject' => ['required', 'string', 'min:3', 'max:200'],
            'description' => ['required', 'string', 'min:3', 'max:20000'],
        ];
    }

    /**
     * Équipe : celle désignée (superviseur) ou, à défaut, celle du créateur — active dans les deux cas.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('team_id')) {
                    return;
                }

                $this->team = $this->filled('team_id')
                    ? Team::query()->where('ulid', $this->string('team_id')->toString())->first()
                    : $this->actor()->team()->where('is_active', true)->first();

                if ($this->team === null) {
                    $validator->errors()->add('team_id', __('tickets.team_required'));

                    return;
                }

                // 🛡️ US-3.1 : la catégorie doit être proposée à l'équipe qui recevra le ticket.
                $category = $validator->errors()->has('category_id') ? null
                    : TicketCategory::query()->with('parent')->where('ulid', strtolower($this->string('category_id')->toString()))->first();

                if ($category !== null && ! app(CategoryAvailability::class)->allows($category, $this->team)) {
                    $validator->errors()->add('category_id', "Cette catégorie n'est pas proposée à l'équipe {$this->team->name}.");
                }
            },
        ];
    }

    public function toData(): CreateTicketData
    {
        return new CreateTicketData(
            customer: Customer::query()->where('ulid', $this->string('customer_id')->toString())->firstOrFail(),
            category: TicketCategory::query()->where('ulid', $this->string('category_id')->toString())->firstOrFail(),
            team: $this->team ?? throw new \LogicException('Équipe non résolue.'),
            channel: TicketChannel::from($this->string('channel')->toString()),
            priority: TicketPriority::from($this->string('priority')->toString()),
            subject: trim($this->string('subject')->toString()),
            description: trim($this->string('description')->toString()),
            idempotencyKey: $this->idempotencyKey(),
        );
    }

    /**
     * Contrôlée avant la validation du corps : une clé invalide est une erreur de protocole (400).
     */
    protected function prepareForValidation(): void
    {
        $this->idempotencyKey();
    }

    private function idempotencyKey(): ?string
    {
        $key = $this->header('Idempotency-Key');

        if ($key === null || $key === '') {
            return null;
        }

        if (preg_match(self::IDEMPOTENCY_KEY, $key) !== 1) {
            throw new ProblemException(
                400,
                'invalid-idempotency-key',
                'Clé d\'idempotence invalide.',
                'L\'en-tête Idempotency-Key doit contenir de 8 à 64 caractères parmi A-Z, a-z, 0-9, « - » et « _ ».',
            );
        }

        return $key;
    }

    /**
     * Catégorie active dont le parent éventuel est lui aussi actif.
     */
    private function activeCategory(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $category = is_string($value)
                ? TicketCategory::query()->with('parent')->where('ulid', $value)->first()
                : null;

            if ($category === null || ! $category->is_active || ($category->parent !== null && ! $category->parent->is_active)) {
                $fail('validation.exists')->translate();
            }
        };
    }

    private function actor(): User
    {
        /** @var User */
        return $this->user();
    }
}
