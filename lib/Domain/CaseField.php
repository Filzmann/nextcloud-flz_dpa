<?php

declare(strict_types=1);

namespace OCA\FlzDpa\Domain;

enum CaseField: string
{
    case EMPLOYEE = 'employee';
    case STATUS = 'status';
    case BR_HOURS = 'br_hours';
    case GF_HOURS = 'gf_hours';
    case EB_STATEMENT = 'eb_statement';
    case ARGUMENTATION = 'argumentation';
    case NEGOTIATION = 'negotiation';
    case DOCUMENTATION_REQUIRED = 'documentation_required';
    case D_MARKED = 'd_marked';
    case SECURITY = 'security';
    /** Ablaufbericht des BR (append-only, nur BR). */
    case REPORT_BR = 'report_br';
    /** Ablaufbericht der GF (append-only, nur GF). */
    case REPORT_GF = 'report_gf';
}
