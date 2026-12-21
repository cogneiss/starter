<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * A media row is reached through the model it belongs to (a member's avatar, the
 * organization's files), written only by AttachScannedMedia and removed by the
 * model or PurgeOrganizationMedia. No user reads, lists or edits one directly,
 * so the policy grants nothing and every ability is denied.
 */
final readonly class MediaPolicy {}
