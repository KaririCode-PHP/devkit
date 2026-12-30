<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

use KaririCode\Devkit\Core\TerminalOutput;

/**
 * Carries the messages of the Model Context Protocol between the client and the server over stdio: one JSON-RPC message
 * per line in each direction, until the client closes standard input. Nothing but protocol messages is written to
 * standard output.
 *
 * @internal
 */
final readonly class McpServer
{
    /** The longest line read, newline excluded: 1 MiB. */
    private const int LINE_LIMIT = 1_048_576;

    /**
     * @param resource $input The stream the client writes to
     * @param resource $output The stream the client reads
     */
    public function __construct(
        private McpProtocol $protocol,
        private mixed $input,
        private mixed $output,
    ) {}

    /** Answer every message until the end of the input; the exit code is always 0. */
    public function serve(): int
    {
        while (false !== ($line = fgets($this->input, self::LINE_LIMIT + 2))) {
            if (! str_ends_with($line, "\n") && ! feof($this->input)) {
                $this->skipRestOfLine();
                $this->send($this->protocol->oversized());

                continue;
            }

            $line = trim($line);
            $reply = '' === $line ? null : $this->protocol->reply($line);

            if (null !== $reply) {
                $this->send($reply);
            }
        }

        return 0;
    }

    private function skipRestOfLine(): void
    {
        do {
            $chunk = fgets($this->input, self::LINE_LIMIT + 2);
        } while (false !== $chunk && ! str_ends_with($chunk, "\n"));
    }

    private function send(string $message): void
    {
        TerminalOutput::send($this->output, $message . "\n");
        fflush($this->output);
    }
}
