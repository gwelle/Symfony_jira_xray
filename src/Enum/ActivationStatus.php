<?php

namespace App\Enums;

enum ActivationStatus: string
{
    // Le compte a été activé avec succès
    case ACTIVATED = 'success';
    // Le compte est déjà activé
    case ALREADY_ACTIVATED = 'already_activated';
    // Le token d'activation est expiré
    case EXPIRED = 'expired';
    // Le token d'activation est invalide
    case INVALID = 'invalid';
    // L'utilisateur est temporairement bloqué
    case BLOCKED = 'blocked';
    // Le token présenté a déjà été remplacé, mais où un nouveau token actif existe et reste valide
    case REPLACED = 'replaced';
    // Aucun token actif retrouvé pour l'utilisateur
    case MISSING_ACTIVE_TOKEN = 'missing_active_token';
}
