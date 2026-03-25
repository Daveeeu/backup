<?php

namespace App\Domain\Subscriptions\Enums;

enum WorkspaceSubscriptionStatus: string
{
    case Active = 'active';
    case Trialing = 'trialing';
    case Canceled = 'canceled';
    case PastDue = 'past_due';
}
