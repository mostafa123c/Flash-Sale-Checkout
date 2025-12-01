<?php

namespace App\Console\Commands;

use App\Services\HoldService;
use Illuminate\Console\Command;

class ExpireHoldsCommand extends Command
{
    protected $signature = 'holds:expire';
    protected $description = 'Expire all holds that have passed their expiration time';

    public function __construct(private HoldService $holdService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $count = $this->holdService->processExpiredHolds();

        $this->info("Expired {$count} holds.");

        return Command::SUCCESS;
    }
}
