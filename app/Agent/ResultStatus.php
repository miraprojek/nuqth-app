<?php

namespace App\Agent;

/**
 * Status hasil Action, sama dengan format hasil tool MCP (SPEC §13.8).
 */
enum ResultStatus: string
{
    case Ok = 'ok';
    case PendingApproval = 'pending_approval';
    case Rejected = 'rejected';
    case Error = 'error';
}
