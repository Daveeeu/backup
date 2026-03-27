<?php

namespace App\Domain\Agents\Enums;

enum AgentCredentialStatus: string
{
    case Active = 'active';
    case Superseded = 'superseded';
    case Revoked = 'revoked';
    case Expired = 'expired';
}
