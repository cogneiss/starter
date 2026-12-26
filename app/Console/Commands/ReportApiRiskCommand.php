<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\AssessApiTokenRisk;
use App\Models\User;
use App\Notifications\ApiRiskDigest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

#[Description('Mail platform admins the API tokens worth a look')]
#[Signature('api:report-risk')]
final class ReportApiRiskCommand extends Command
{
    private const int MAX_ROWS = 50;

    /**
     * One mail to each active platform admin, suspicious tokens first. Nothing
     * is sent when every token is ok or the switch is off.
     */
    public function handle(AssessApiTokenRisk $assess): int
    {
        if (! config()->boolean('api.risk.digest')) {
            $this->components->info('The API risk digest is switched off.');

            return self::SUCCESS;
        }

        $risks = array_slice($assess->handle(), 0, self::MAX_ROWS);

        if ($risks === []) {
            $this->components->info('No API token is worth a look.');

            return self::SUCCESS;
        }

        $admins = User::query()->where('is_super_admin', true)->where('is_active', true)->get();

        Notification::send($admins, new ApiRiskDigest($risks));

        $this->components->info(sprintf('Mailed %d admins about %d tokens.', $admins->count(), count($risks)));

        return self::SUCCESS;
    }
}
