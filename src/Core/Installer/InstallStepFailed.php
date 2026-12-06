<?php

namespace HashtagCms\Core\Installer;

/** An install step ({@see InstallSteps}) failed: the command, what went wrong and the command's own output. */
class InstallStepFailed extends \RuntimeException
{
    public function __construct(public string $command, public string $reason, public string $output = '', ?\Throwable $previous = null)
    {
        $message = "\"$command\" failed: $reason";
        if ($output !== '' && ! str_contains($reason, $output)) {
            $message .= "\n" . $output;
        }
        parent::__construct($message, 0, $previous);
    }
}
