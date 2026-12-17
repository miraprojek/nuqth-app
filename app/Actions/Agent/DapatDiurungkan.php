<?php

namespace App\Actions\Agent;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\JejakAudit;

/**
 * Action R1 yang hasilnya dapat diurungkan agent pembuatnya dalam 24 jam (tool `agent_undo`, D-126).
 */
interface DapatDiurungkan
{
    /** Kembalikan perubahan yang dicatat baris audit ini. */
    public function urungkan(JejakAudit $audit, Actor $actor): ActionResult;
}
