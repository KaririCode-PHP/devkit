<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use stdClass;

/**
 * OWASP ZAP active scan of one authorized application on the loopback interface. ZAP crawls the application
 * from its root, attacks what it finds and writes a report. Only the request method, the path, the name of
 * the input, the rule and its classification are kept: never a title, a description, an attack or a response.
 */
final class ZapDastAdapter implements ScanProvider
{
    public const string ID = 'zap-dast';

    private const string CONTEXT = 'kcode';

    /** Largest report that is read: the description of each alert is most of a report, which a scan of minutes keeps far below this. */
    private const int REPORT_BYTES = 8_388_608;

    /** Memory reserved for reading and decoding a report, as a multiple of its size: the factor of the Trivy reports, also mostly text. */
    private const int MEMORY_FACTOR = 5;

    /** Longest subject a finding holds. */
    private const int SUBJECT_BYTES = 1024;

    private bool $strayed = false;
    private bool $tooLarge = false;

    /**
     * @param string $launcher Canonical path of the zap.sh of an extracted ZAP release
     * @param string $workspace Private directory of this run that holds `home`, `tmp` and `zap`; ZAP reads its plan from it and writes its report to it
     * @param int $port Free loopback port for the proxy ZAP always starts
     * @param string|null $javaHome Java installation to run ZAP with; null takes `java` from /usr/bin or /bin
     */
    public function __construct(
        private readonly string $version,
        private readonly string $sha256,
        private readonly LoopbackTarget $target,
        private readonly string $launcher,
        private readonly string $workspace,
        private readonly int $port,
        private readonly ?string $javaHome = null,
    ) {
        if (! self::supports($version) || $port < 1 || $port > 65_535 || $port === $target->port) {
            throw new InvalidArgumentException('Unsupported ZAP version or proxy port.');
        }
    }

    /** Stable 2.x releases from 2.17.1, the release this integration was validated with. */
    public static function supports(string $version): bool
    {
        return 1 === preg_match('/\A2\.[0-9]{1,3}\.[0-9]{1,3}\z/', $version) && version_compare($version, '2.17.1', '>=');
    }

    /**
     * A loopback port that is free now and is not the one of the target; null when none can be reserved.
     * ZAP starts a proxy even for a scan that uses none, and ends when its default port, 8080, is taken.
     */
    public static function proxyPort(LoopbackTarget $target): ?int
    {
        for ($attempt = 0; $attempt < 8; ++$attempt) {
            $socket = @stream_socket_server('tcp://127.0.0.1:0');
            if (false === $socket) {
                return null;
            }
            $name = stream_socket_get_name($socket, false);
            fclose($socket);
            $port = false === $name ? 0 : (int) substr($name, (int) strrpos($name, ':') + 1);
            if ($port > 0 && $port !== $target->port) {
                return $port;
            }
        }

        return null;
    }

    #[\Override]
    public function id(): string
    {
        return self::ID;
    }

    /**
     * The pin covers the launcher only, so the installation behind it must at least belong to one user, and
     * hold the program file of the declared release.
     */
    #[\Override]
    public function refusal(): ?string
    {
        clearstatcache(true);
        $installation = \dirname($this->launcher);
        if ('zap.sh' !== basename($this->launcher) || ! self::owned($installation, true) || ! self::owned($installation . '/lib', true)
            || ! self::owned($installation . '/plugin', true) || ! self::owned($installation . '/zap-' . $this->version . '.jar', false)) {
            return 'The ZAP launcher must be the zap.sh of an extracted release of the declared version, in an installation only its owner can write: zap-<version>.jar, lib and plugin are expected beside it.';
        }
        if (null !== $this->javaHome && (realpath($this->javaHome) !== $this->javaHome || ! is_file($this->javaHome . '/bin/java') || ! is_executable($this->javaHome . '/bin/java'))) {
            return '--java-home must be the canonical path of a directory that holds an executable bin/java.';
        }

        // The Java options below are split at spaces, and a quote would end one early.
        return 1 === preg_match('~\A/[A-Za-z0-9._/+-]{1,3000}\z~', $this->workspace)
            ? null
            : 'The temporary directory cannot be passed to Java: its path may hold letters, digits and the characters / . _ + - only.';
    }

    /**
     * Explicit environment of the scan: nothing is inherited, so no proxy setting, credential or ZAP option
     * of the caller reaches it.
     * @return array<string, string>
     */
    public function environment(): array
    {
        $home = $this->workspace . '/home';
        $temporary = $this->workspace . '/tmp';

        return [
            'PATH' => '/usr/bin:/bin', 'HOME' => $home, 'TMPDIR' => $temporary,
            // Java reads neither HOME nor TMPDIR. Without these options ZAP keeps preferences in the home
            // directory of the user, and the JVM a performance file in /tmp.
            'JAVA_TOOL_OPTIONS' => \sprintf('-Duser.home=%s -Djava.io.tmpdir=%s -XX:-UsePerfData', $home, $temporary),
            ...(null === $this->javaHome ? [] : ['JAVA_HOME' => $this->javaHome]),
        ];
    }

    /**
     * The automation plan ZAP runs, as JSON, which is also YAML: crawl the target, attack what was found and
     * write the report. It sets no time limit: the limit of the run is the only one, so a slow scan ends as
     * a timeout, never as a shorter scan that looks complete.
     */
    public function plan(): string
    {
        $origin = $this->target->origin;

        return json_encode([
            'env' => [
                'contexts' => [[
                    'name' => self::CONTEXT,
                    // ZAP takes each URL as a prefix: without the final slash, port 8080 also admits port 80801.
                    'urls' => [$origin . '/'],
                    // Whatever is not this exact origin is excluded, and an exclusion prevails over any inclusion.
                    'excludePaths' => ['^(?!' . str_replace('.', '\\.', $origin) . '(?:/.*)?$).*$'],
                ]],
                'parameters' => ['failOnError' => true, 'failOnWarning' => false, 'continueOnFailure' => false, 'progressToStdout' => false],
            ],
            'jobs' => [
                ['type' => 'spider', 'parameters' => ['context' => self::CONTEXT]],
                ['type' => 'passiveScan-wait', 'parameters' => new stdClass()],
                [
                    'type' => 'activeScan', 'parameters' => ['context' => self::CONTEXT],
                    // The one rule that drives a browser: a browser makes requests of its own, and outlives a stopped scan.
                    'policyDefinition' => ['rules' => [['id' => 40026, 'name' => 'DOM XSS', 'threshold' => 'Off']]],
                ],
                ['type' => 'passiveScan-wait', 'parameters' => new stdClass()],
                ['type' => 'report', 'parameters' => ['template' => 'traditional-json', 'reportDir' => $this->workspace, 'reportFile' => 'report.json']],
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    #[\Override]
    public function arguments(): array
    {
        if (null !== $this->refusal()) {
            throw new InvalidArgumentException('The application cannot be scanned reliably.');
        }

        return [
            // Run the plan and end; make no request ZAP was not asked for, such as its check for updates.
            '-cmd', '-silent', '-dir', $this->workspace . '/zap',
            // ZAP listens while it scans: its proxy, its API and the receiver of out-of-band callbacks, which
            // listens on every interface unless told otherwise. All stay on the loopback, and the API is off.
            '-host', '127.0.0.1', '-port', (string) $this->port, '-config', 'api.enabled=false',
            '-config', 'oast.callback.localaddr=127.0.0.1', '-config', 'oast.callback.remoteaddr=127.0.0.1',
            '-autorun', $this->workspace . '/plan.yaml',
        ];
    }

    #[\Override]
    public function normalize(BoundedResult $result): array
    {
        $this->strayed = false;
        $this->tooLarge = false;
        // ZAP ends with 1 after an error of its plan and with 2 after a warning: neither is a complete scan.
        if (ExecutionOutcome::Completed !== $result->outcome || 0 !== $result->exitCode) {
            throw new InvalidArgumentException('ZAP did not complete its plan.');
        }
        $file = $this->workspace . '/report.json';
        clearstatcache(true, $file);
        $size = is_file($file) ? filesize($file) : false;
        $this->tooLarge = false !== $size && ($size > self::REPORT_BYTES || ! DocumentFile::fits($size, self::MEMORY_FACTOR));
        $bytes = false === $size || $this->tooLarge ? null : DocumentFile::read($file, self::REPORT_BYTES);
        if (null === $bytes) {
            throw new InvalidArgumentException('ZAP wrote no report, or one too large to read.');
        }
        $report = json_decode($bytes, false, 32, JSON_THROW_ON_ERROR);
        unset($bytes);
        $sites = $report instanceof stdClass ? ($report->site ?? null) : null;
        if (! $report instanceof stdClass || 'ZAP' !== ($report->{'@programName'} ?? null) || $this->version !== ($report->{'@version'} ?? null)
            || ! \is_array($sites) || ! array_is_list($sites)) {
            throw new InvalidArgumentException('Unsupported ZAP report, or the launcher is not the declared release.');
        }
        // ZAP lists every site it holds a request for: no site means that nothing was scanned.
        if ([] === $sites) {
            throw new InvalidArgumentException('ZAP reports no request to the target.');
        }
        $findings = [];
        foreach ($sites as $site) {
            $alerts = $site instanceof stdClass ? ($site->alerts ?? null) : null;
            if (! $site instanceof stdClass || ! \is_array($alerts) || ! array_is_list($alerts)) {
                throw new InvalidArgumentException('Invalid ZAP site.');
            }
            // Another site than the target means that requests left it.
            if ($this->target->origin !== ($site->{'@name'} ?? null)) {
                $this->strayed = true;

                throw new InvalidArgumentException('ZAP reports a site that is not the target.');
            }
            foreach ($alerts as $alert) {
                foreach ($this->alert($alert) as $finding) {
                    $findings[] = $finding;
                }
            }
        }
        $normalized = FindingSet::normalize($findings);
        if (\count($normalized) > ProviderScanReport::MAX_FINDINGS) {
            $this->tooLarge = true;

            throw new InvalidArgumentException('ZAP reported more alerts than one report holds.');
        }

        return $normalized;
    }

    /**
     * Whether the last report named a site or a request outside the target. Its result was not admitted:
     * the scan may have reached something it was not authorized for.
     */
    public function strayed(): bool
    {
        return $this->strayed;
    }

    /**
     * Whether the last report held more than can be listed: over the size or the memory it is read with, more
     * findings than one report holds, or a request too long to name. It is not a clean result.
     */
    public function tooLarge(): bool
    {
        return $this->tooLarge;
    }

    /** @return list<SecurityFinding> One finding for each request the alert names */
    private function alert(mixed $alert): array
    {
        $rule = $alert instanceof stdClass ? ($alert->alertRef ?? null) : null;
        // The risk ZAP grades an alert with: it has no grade above high.
        $severity = match ($alert instanceof stdClass ? ($alert->riskcode ?? null) : null) {
            '0' => 'info', '1' => 'low', '2' => 'medium', '3' => 'high', default => null,
        };
        // 4 marks an alert a person confirmed; 0, a false positive, is never written to a report.
        $confidence = match ($alert instanceof stdClass ? ($alert->confidence ?? null) : null) {
            '1' => 'low', '2' => 'medium', '3', '4' => 'high', default => null,
        };
        $weakness = $alert instanceof stdClass ? ($alert->cweid ?? null) : null;
        $instances = $alert instanceof stdClass ? ($alert->instances ?? null) : null;
        if (! \is_string($rule) || 1 !== preg_match('/\A[0-9]{1,9}(?:-[0-9]{1,4})?\z/', $rule) || null === $severity || null === $confidence
            || ! \is_string($weakness) || 1 !== preg_match('/\A(?:-1|0|[1-9][0-9]{0,8})\z/', $weakness)
            || ! \is_array($instances) || ! array_is_list($instances) || [] === $instances) {
            throw new InvalidArgumentException('Invalid ZAP alert.');
        }
        $findings = [];
        foreach ($instances as $instance) {
            $url = $instance instanceof stdClass ? ($instance->uri ?? null) : null;
            $method = $instance instanceof stdClass ? ($instance->method ?? null) : null;
            $input = $instance instanceof stdClass ? ($instance->param ?? null) : null;
            if (! \is_string($url) || ! \is_string($method) || 1 !== preg_match('/\A[A-Z]{1,16}\z/', $method) || ! \is_string($input)) {
                throw new InvalidArgumentException('Invalid ZAP alert instance.');
            }
            $path = $this->target->path($url);
            if (null === $path) {
                $this->strayed = true;

                throw new InvalidArgumentException('ZAP reports a request outside the target.');
            }
            // The query is left out: it holds the attack, and can hold a token of the application.
            $subject = $method . ':' . self::token($path) . ('' === $input ? '' : '@' . self::token($input));
            // A longer request cannot be named, and leaving it out would hide a finding.
            if (\strlen($subject) > self::SUBJECT_BYTES) {
                $this->tooLarge = true;

                throw new InvalidArgumentException('ZAP reports a request too long to name.');
            }
            $findings[] = SecurityFinding::fromArray([
                'schema_version' => '1.0', 'provider' => self::ID, 'provider_version' => $this->version,
                'provider_sha256' => $this->sha256, 'category' => 'other', 'subject_kind' => 'control',
                'subject' => $subject,
                'line' => null, 'rule' => $rule, 'occurrence' => $rule,
                'severity' => $severity, 'confidence' => $confidence,
                'cve' => null, 'cwe' => \in_array($weakness, ['-1', '0'], true) ? null : 'CWE-' . $weakness,
                'cvss_tenths' => null, 'cvss_vector' => null,
            ]);
        }

        return $findings;
    }

    /** A path or an input name ZAP reports, as part of a subject: a byte outside the subject alphabet becomes an underscore. */
    private static function token(string $value): string
    {
        return (string) preg_replace('~[^A-Za-z0-9._:/@+\~-]~', '_', $value);
    }

    /** Whether the path is a directory, or a regular file, that only its owner can write; a link is neither. */
    private static function owned(string $path, bool $directory): bool
    {
        $status = @lstat($path);

        return false !== $status && ($directory ? 0o040000 : 0o100000) === ($status['mode'] & 0o170000) && 0 === ($status['mode'] & 0o022);
    }
}
