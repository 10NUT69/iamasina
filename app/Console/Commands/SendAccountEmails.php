<?php

namespace App\Console\Commands;

use App\Services\AccountEmails;
use Illuminate\Console\Command;

class SendAccountEmails extends Command
{
    protected $signature = 'emails:send-pending';

    protected $description = 'Trimite notificările programate și reîncearcă expedierile eșuate.';

    public function handle(AccountEmails $emails): int
    {
        $this->info('Emailuri trimise: '.$emails->sendDue());

        return self::SUCCESS;
    }
}
