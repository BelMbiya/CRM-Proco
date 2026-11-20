<?php

namespace App\Services\Tickets\Exceptions;

use RuntimeException;

/**
 * Pièce jointe refusée à l'inspection ; le message est destiné à l'utilisateur (aucun détail interne).
 */
final class RejectedAttachment extends RuntimeException {}
