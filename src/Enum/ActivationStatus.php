<?php

namespace App\Enums;

enum ActivationStatus: string
{
    case ACTIVATED = 'success';
    case ALREADY_ACTIVATED = 'already_activated';
    case EXPIRED = 'expired';
    case INVALID = 'invalid';
    case BLOCKED = 'blocked';

    // le token présenté a déjà été remplacé, mais où un nouveau token actif existe et reste valide
    case REPLACED = 'replaced';
}
