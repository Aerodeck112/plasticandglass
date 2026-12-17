<?php

namespace App\Services\EmailMarketing;

use RuntimeException;

/** A campaign transition that is not allowed (wrong status, failed checklist, missing permission). */
class CampaignWorkflowException extends RuntimeException {}
