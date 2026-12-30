<?php

namespace App\Console\Commands;

use App\Services\ClientNumbers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Gives a client number to every client who has none, oldest client first. New clients get theirs as they
 * are added, so this is for the clients who were on the list before client numbers were.
 */
class NumberClients extends Command
{
    protected $signature = 'clinic:number-clients';

    protected $description = 'Give every client without a client number the next ones, oldest first; a client who has a number keeps it, so it is safe to run again';

    public function handle(ClientNumbers $numbers): int
    {
        $filled = $numbers->fillMissing();
        $inUse = DB::table('clients')->selectRaw('count(*) as clients, min(client_number) as lowest, max(client_number) as highest')->first();

        $this->line('Clients on the list: '.number_format((int) $inUse->clients));
        $this->line($filled['given']
            ? 'Numbered now: '.number_format($filled['given']).' ('.$filled['first'].' to '.$filled['last'].')'
            : 'Every client already has a number.');
        if ($inUse->clients) {
            $this->line('Client numbers in use: '.$inUse->lowest.' to '.$inUse->highest);
        }
        $this->info('The next new client gets '.$numbers->upcoming().'.');

        return self::SUCCESS;
    }
}
