<?php

namespace App\Agent;

/**
 * Keputusan RiskPolicy untuk satu pasangan (Action, Actor).
 */
enum Decision: string
{
    case Execute = 'execute';
    case RequireApproval = 'require_approval';
    case Reject = 'reject';
}
