<?php

namespace App\Http\Requests\Tickets;

use App\Models\TicketComment;
use App\Services\Tickets\AttachmentInspector;
use App\Services\Tickets\Exceptions\RejectedAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTicketAttachmentRequest extends TicketActionRequest
{
    /** @var array{mime: string, extension: string}|null */
    private ?array $inspection = null;

    protected function ability(): string
    {
        return 'comment';
    }

    /**
     * Pas de `version` : joindre une pièce ne modifie pas l'état du ticket.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.AttachmentInspector::MAX_KILOBYTES],
            // Le commentaire doit appartenir à CE ticket (pas d'association croisée).
            'comment_id' => [
                'sometimes',
                'nullable',
                'string',
                'size:26',
                Rule::exists(TicketComment::class, 'ulid')->where('ticket_id', $this->ticket()->id),
            ],
        ];
    }

    /**
     * Inspection du contenu réel, après les contrôles de présence et de taille.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('file')) {
                return;
            }

            try {
                $this->inspection = app(AttachmentInspector::class)->inspect(
                    $this->uploaded()->getPathname(),
                    $this->uploaded()->getClientOriginalName(),
                );
            } catch (RejectedAttachment $e) {
                $validator->errors()->add('file', $e->getMessage());
            }
        }];
    }

    public function uploaded(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }

    /**
     * @return array{mime: string, extension: string}
     */
    public function inspection(): array
    {
        return $this->inspection ?? throw new \LogicException('Pièce jointe non inspectée.');
    }

    public function comment(): ?TicketComment
    {
        return $this->filled('comment_id')
            ? TicketComment::query()->where('ulid', $this->string('comment_id')->toString())->first()
            : null;
    }
}
