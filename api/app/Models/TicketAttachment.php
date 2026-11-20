<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\UsesTimestampTz;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pièce jointe d'un ticket (éventuellement rattachée à un commentaire). Ajout seul.
 *
 * @property int $id
 * @property string $ulid
 * @property int $ticket_id
 * @property int|null $comment_id
 * @property int $uploaded_by
 * @property string $original_name nom d'affichage, jamais utilisé comme chemin
 * @property string $stored_path chemin relatif au disque privé
 * @property string $mime_type type réel détecté sur le contenu
 * @property int $size
 * @property string $sha256
 * @property Carbon $created_at
 * @property-read User $uploader FK non nulle
 * @property-read Ticket $ticket FK non nulle
 * @property-read TicketComment|null $comment
 */
class TicketAttachment extends Model
{
    use AppendOnly, HasUlids, UsesTimestampTz;

    public const UPDATED_AT = null;

    /** Disque privé (storage/app/private), jamais servi directement par le serveur web. */
    public const DISK = 'local';

    protected $guarded = ['id', 'ulid'];

    protected $hidden = ['id', 'stored_path'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /** @return BelongsTo<TicketComment, $this> */
    public function comment(): BelongsTo
    {
        return $this->belongsTo(TicketComment::class, 'comment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
