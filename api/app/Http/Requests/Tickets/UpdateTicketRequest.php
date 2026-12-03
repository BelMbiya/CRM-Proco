<?php

namespace App\Http\Requests\Tickets;

use App\Domain\Ticket\TicketPriority;
use App\Models\TicketCategory;
use App\Rules\ActiveCategory;
use App\Services\Tickets\CategoryAvailability;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Reclassification d'un ticket : priorité, catégorie, objet. Le statut, l'assigné et la
 * référence ne se modifient JAMAIS ici (machine à états, assignation, séquence) : refusés.
 */
class UpdateTicketRequest extends TicketActionRequest
{
    private const FIELDS = ['priority', 'category_id', 'subject'];

    protected function ability(): string
    {
        return 'transition';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'priority' => ['sometimes', 'string', Rule::enum(TicketPriority::class)],
            'category_id' => ['sometimes', 'string', 'size:26', new ActiveCategory],
            'subject' => ['sometimes', 'string', 'min:3', 'max:200'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_keys($this->all()) as $key) {
                if (! in_array($key, [...self::FIELDS, 'version'], true)) {
                    $validator->errors()->add((string) $key, 'Ce champ ne peut pas être modifié ici.');
                }
            }

            if (array_intersect(array_keys($this->all()), self::FIELDS) === []) {
                $validator->errors()->add('priority', 'Indiquez au moins une modification.');
            }

            // 🛡️ US-3.1 : la nouvelle catégorie doit être proposée à l'équipe du ticket.
            if ($this->has('category_id') && ! $validator->errors()->has('category_id')) {
                $category = TicketCategory::query()->with('parent')->where('ulid', strtolower($this->string('category_id')->toString()))->first();
                $team = $this->ticket()->team;

                if ($category !== null && ! app(CategoryAvailability::class)->allows($category, $team)) {
                    $validator->errors()->add('category_id', "Cette catégorie n'est pas proposée à l'équipe {$team->name}.");
                }
            }
        }];
    }

    /**
     * @return array{priority?: TicketPriority, category_id?: int, subject?: string}
     */
    public function changes(): array
    {
        $changes = [];

        if ($this->has('priority')) {
            $changes['priority'] = TicketPriority::from($this->string('priority')->toString());
        }
        if ($this->has('category_id')) {
            $changes['category_id'] = (int) TicketCategory::query()->where('ulid', strtolower($this->string('category_id')->toString()))->value('id');
        }
        if ($this->has('subject')) {
            $changes['subject'] = trim($this->string('subject')->toString());
        }

        return $changes;
    }
}
