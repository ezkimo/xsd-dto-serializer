<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Generation;

interface ExcludedMemberDecision
{
    /**
     * Decides whether a required element from an excluded namespace should be
     * implemented as an xsd:string fallback instead of being omitted.
     */
    public function shouldImplementAsString(ExcludedMember $member): bool;
}
