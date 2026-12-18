<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Tests\Integration;

use MMNewmedia\XsdDtoSerializer\Generation\ExcludedMember;
use MMNewmedia\XsdDtoSerializer\Generation\ExcludedMemberDecision;
use Override;

final class RecordingExcludedMemberDecision implements ExcludedMemberDecision
{
    /** @var list<ExcludedMember> */
    public array $calls = [];

    public function __construct(private readonly bool $answer)
    {
    }

    #[Override]
    public function shouldImplementAsString(ExcludedMember $member): bool
    {
        $this->calls[] = $member;

        return $this->answer;
    }
}
