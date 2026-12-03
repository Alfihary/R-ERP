<?php

declare(strict_types=1);

namespace App\Domain\Tickets;

interface ProductTicketEmailRequesterProfileContextContract
{
    /** @return array<string, mixed>|null */
    public function findTicketContextWithRequesterProfile(int $ticketId): ?array;
}
