<?php

declare(strict_types=1);

namespace MMNewmedia\XsdDtoSerializer\Cli;

use MMNewmedia\XsdDtoSerializer\Generation\ExcludedMember;
use MMNewmedia\XsdDtoSerializer\Generation\ExcludedMemberDecision;
use Override;
use RuntimeException;

final class CliExcludedMemberDecision implements ExcludedMemberDecision
{
    /**
     * @param resource|null $input
     * @param resource|null $output
     */
    public function __construct(
        private mixed $input = null,
        private mixed $output = null,
        private ?bool $interactive = null,
    ) {
    }

    #[Override]
    public function shouldImplementAsString(ExcludedMember $member): bool
    {
        /** @var resource|null $input */
        $input = $this->input();
        /** @var resource|null $output */
        $output = $this->output();

        if ($input === null || $output === null || !$this->isInteractive($input, $output)) {
            throw new RuntimeException(sprintf(
                'Cannot ask whether required element "%s" in class "%s" should be implemented as xsd:string: CLI is not interactive. Set skipExcludedRequired to true or provide an ExcludedMemberDecision.',
                $member->label(),
                $member->ownerClass,
            ));
        }

        fwrite($output, $member->description() . "\nImplement it as xsd:string? [y/n] ");

        while (true) {
            $line = fgets($input);

            if ($line === false) {
                throw new RuntimeException(sprintf(
                    'No answer received for required element "%s" in class "%s".',
                    $member->label(),
                    $member->ownerClass,
                ));
            }

            $answer = strtolower(trim($line));

            if (in_array($answer, ['y', 'yes'], true)) {
                return true;
            }

            if (in_array($answer, ['n', 'no'], true)) {
                return false;
            }

            fwrite($output, 'Please answer with y or n: ');
        }
    }

    /**
     * @return resource|null
     */
    private function input(): mixed
    {
        if ($this->input !== null) {
            return $this->input;
        }

        return defined('STDIN') ? constant('STDIN') : null;
    }

    /**
     * @return resource|null
     */
    private function output(): mixed
    {
        if ($this->output !== null) {
            return $this->output;
        }

        return defined('STDOUT') ? constant('STDOUT') : null;
    }

    /**
     * @param resource $input
     * @param resource $output
     */
    private function isInteractive(mixed $input, mixed $output): bool
    {
        if ($this->interactive !== null) {
            return $this->interactive;
        }

        return stream_isatty($input) && stream_isatty($output);
    }
}
