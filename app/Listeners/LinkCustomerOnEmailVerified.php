<?php

namespace App\Listeners;

use App\Services\CustomerLinkService;
use Illuminate\Auth\Events\Verified;

class LinkCustomerOnEmailVerified
{
    public function __construct(private readonly CustomerLinkService $links) {}

    public function handle(Verified $event): void
    {
        $this->links->linkOrCreateFor($event->user);
    }
}
