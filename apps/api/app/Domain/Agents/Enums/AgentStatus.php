<?php

namespace App\Domain\Agents\Enums;

enum AgentStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Revoked = 'revoked';
    case Offline = 'offline';
}
