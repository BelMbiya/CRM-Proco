<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Réponse à une question lors d'une tentative (ajout seul). Valeur jsonb : texte, nombre ou liste.
 *
 * @property int $call_attempt_id
 * @property string $question_key
 * @property string|int|float|list<string> $value
 */
class CallAnswer extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'call_attempt_id';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['value' => 'json', 'created_at' => 'datetime'];
    }
}
