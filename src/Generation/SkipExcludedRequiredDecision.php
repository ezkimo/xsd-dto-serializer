<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Generation;

use Override;

final readonly class SkipExcludedRequiredDecision implements ExcludedMemberDecision
{
    #[Override]
    public function shouldImplementAsString(ExcludedMember $member): bool
    {
        return false;
    }
}
