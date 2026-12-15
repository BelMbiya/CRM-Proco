<?php

namespace App\Http\Requests\Campaigns;

use App\Http\Requests\Campaigns\Concerns\ValidatesAssignment;
use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Importer une liste d'appels, attribuée ou non (US-B3) : CSV (séparateur « ; », « , » ou tabulation) ou Excel .xlsx, 5 Mo au plus.
 * 🛡️ Extension ET type réel contrôlés (un exécutable renommé est refusé).
 */
class ImportContactsRequest extends FormRequest
{
    use ValidatesAssignment;

    public const MAX_KILOBYTES = 5120;

    public function authorize(): bool
    {
        return Gate::allows('manage', Campaign::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'extensions:csv,txt,xlsx', 'mimes:csv,txt,xlsx'],
            ...$this->assignmentRules(),
        ];
    }
}
