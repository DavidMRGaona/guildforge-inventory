<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

/**
 * The general assembly that approved a closing, as the form sends it
 */
final readonly class ApprovalDTO
{
    /**
     * @param  string  $approvedOn  the day of the assembly, Y-m-d
     * @param  string  $reference  the minutes that record it («Acta de la asamblea ordinaria»)
     */
    public function __construct(
        public string $approvedOn,
        public string $reference,
    ) {}
}
