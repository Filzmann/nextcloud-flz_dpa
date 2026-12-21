<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Db;

enum CaseAuditAction: string
{
    case CREATE = 'create';
    case READ = 'read';
    case UPDATE = 'update';
    case CONFIRM_CLOSURE = 'confirm_closure';
    case CONFIRM_REOPENING = 'confirm_reopening';
    case WITHDRAW_CONFIRMATION = 'withdraw_confirmation';
    case PAUSE = 'pause';
    case RESUME = 'resume';
    case RELEASE = 'release';
    case REVOKE = 'revoke';
    case LOG_ENTRY_ADDED = 'log_entry_added';
}
