<?php

require_once __DIR__ . '/CpanelDnsClient.php';

/**
 * Zone file parser and importer for cPanel DNS.
 *
 * This class handles parsing BIND/Cloudflare-style zone files and importing
 * them into cPanel via the API.
 */
class ZoneImporter
{
    /**
     * Decide whether a record should be skipped during import.
     *
     * By default, no records are skipped. If you want to protect certain records
     * on your own server, you can edit the $skipMatrix below with your own
     * domain names and types.
     *
     * @param string $fqdn Normalized record name (no trailing dot)
     * @param string $type DNS record type (A, MX, CNAME, TXT, ...)
     * @return bool
     */
    public static function shouldSkipImportRecord($fqdn, $type)
    {
        $name = strtolower(rtrim($fqdn, '.'));
        $type = strtoupper($type);

        // Populate this matrix with your own "protected" records if needed.
        // Example:
        // ['name' => 'example.com', 'type' => 'A'],
        // ['name' => 'mail.example.com', 'type' => 'MX'],
        $skipMatrix = [
        ];

        foreach ($skipMatrix as $rule) {
            if ($name === $rule['name'] && $type === $rule['type']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse a BIND/Cloudflare style zone file into an array of records that can be
     * sent to cPanel DNS APIs.
     *
     * Supported types: A, AAAA, CNAME, MX, TXT, SRV
     *
     * @param string $filePath
     * @return array<int,array<string,mixed>>
     */
    public static function parseBindZoneFile($filePath)
    {
        if (!is_readable($filePath)) {
            throw new RuntimeException('Zone file is not readable: ' . $filePath);
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new RuntimeException('Failed to read zone file: ' . $filePath);
        }

        $records           = [];
        $defaultTtl        = 3600;
        $originFqdn        = null;
        $inTxtMultiline    = false;
        $txtBuffer         = '';
        $txtCurrentName    = null;
        $txtCurrentTtl     = null;

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || $line[0] === ';') {
                continue;
            }

            if (stripos($line, '$TTL') === 0) {
                $parts      = preg_split('/\s+/', $line);
                $defaultTtl = isset($parts[1]) && ctype_digit($parts[1]) ? (int) $parts[1] : $defaultTtl;
                continue;
            }

            // Handle continuation lines for TXT records enclosed in parentheses
            if ($inTxtMultiline) {
                $txtBuffer .= ' ' . $line;
                if (strpos($line, ')') !== false) {
                    // End of TXT record
                    $txtValue = trim($txtBuffer);
                    $txtValue = preg_replace('/^\(|\)$/', '', $txtValue);
                    $txtValue = trim($txtValue);
                    // Remove surrounding quotes if present
                    if (strlen($txtValue) >= 2 && $txtValue[0] === '"' && substr($txtValue, -1) === '"') {
                        $txtValue = substr($txtValue, 1, -1);
                    }

                    $records[] = [
                        'domain'  => $originFqdn ? rtrim($originFqdn, '.') : null,
                        'name'    => $txtCurrentName,
                        'type'    => 'TXT',
                        'txtdata' => $txtValue,
                        'ttl'     => $txtCurrentTtl ?: $defaultTtl,
                    ];

                    $inTxtMultiline = false;
                    $txtBuffer      = '';
                    $txtCurrentName = null;
                    $txtCurrentTtl  = null;
                }
                continue;
            }

            $parts = preg_split('/\s+/', $line);
            if (count($parts) < 4) {
                continue;
            }

            // BIND order: name [TTL] [class] type rdata...
            $name = $parts[0];
            $i    = 1;

            $ttl   = null;
            $class = null;

            if (isset($parts[$i]) && ctype_digit($parts[$i])) {
                $ttl = (int) $parts[$i];
                $i++;
            }

            if (isset($parts[$i]) && preg_match('/^(IN|CH|HS)$/i', $parts[$i])) {
                $class = strtoupper($parts[$i]);
                $i++;
            }

            if (!isset($parts[$i])) {
                continue;
            }

            $type = strtoupper($parts[$i]);
            $i++;

            if (!isset($parts[$i])) {
                continue;
            }

            $rdataParts = array_slice($parts, $i);

            // Derive origin from first NS record if not already set
            if ($originFqdn === null && $type === 'NS') {
                $originFqdn = rtrim($name, '.') . '.';
            }

            // Skip SOA and NS records (zone should already exist on the server)
            if ($type === 'SOA' || $type === 'NS') {
                continue;
            }

            if ($originFqdn === null) {
                // Try to guess origin from name if possible
                if ($name === '@') {
                    // Cannot infer without more context; skip for safety
                    continue;
                }
                $originFqdn = rtrim($name, '.') . '.';
            }

            $domain = rtrim($originFqdn, '.');

            // Build FQDN for record name
            if ($name === '@') {
                $fqdn = $originFqdn;
            } elseif (substr($name, -1) === '.') {
                // Already a fully-qualified name
                $fqdn = $name;
            } else {
                // If the label already appears to include the origin, do not append it again
                $originNoDot = rtrim($originFqdn, '.');
                if (
                    $originNoDot !== '' &&
                    preg_match('/\.?' . preg_quote($originNoDot, '/') . '$/i', $name)
                ) {
                    $fqdn = $name;
                } else {
                    $fqdn = $name . '.' . $originFqdn;
                }
            }

            $fqdn = rtrim($fqdn, '.');
            $ttlValue = $ttl ?: $defaultTtl;

            // For cPanel API2, the "domain" parameter is the zone (e.g. example.com)
            // and "name" is typically relative to that zone (e.g. "sub" instead of "sub.example.com").
            $relativeName = $fqdn;
            $originNoDot  = rtrim($originFqdn, '.');
            if ($originNoDot !== '') {
                $fqdnLower     = strtolower($fqdn);
                $originLower   = strtolower($originNoDot);
                $suffix        = '.' . $originLower;
                $suffixLength  = strlen($suffix);

                if ($fqdnLower === $originLower) {
                    // Zone apex
                    $relativeName = $originNoDot;
                } elseif (strlen($fqdnLower) > $suffixLength && substr($fqdnLower, -$suffixLength) === $suffix) {
                    // Something like "sub.example.com" -> "sub"
                    $relativeName = substr($fqdn, 0, -$suffixLength);
                }
            }

            switch ($type) {
                case 'A':
                    if (!isset($rdataParts[0])) {
                        break;
                    }
                    if (self::shouldSkipImportRecord($fqdn, $type)) {
                        break;
                    }
                    $records[] = [
                        'domain'  => $domain,
                        'name'    => $relativeName,
                        'type'    => 'A',
                        'address' => $rdataParts[0],
                        'ttl'     => $ttlValue,
                    ];
                    break;

                case 'AAAA':
                    if (!isset($rdataParts[0])) {
                        break;
                    }
                    if (self::shouldSkipImportRecord($fqdn, $type)) {
                        break;
                    }
                    $records[] = [
                        'domain'  => $domain,
                        'name'    => $relativeName,
                        'type'    => 'AAAA',
                        'address' => $rdataParts[0],
                        'ttl'     => $ttlValue,
                    ];
                    break;

                case 'CNAME':
                    if (!isset($rdataParts[0])) {
                        break;
                    }
                    $target = rtrim($rdataParts[0], '.');
                    if (self::shouldSkipImportRecord($fqdn, $type)) {
                        break;
                    }
                    $records[] = [
                        'domain' => $domain,
                        'name'   => $relativeName,
                        'type'   => 'CNAME',
                        'cname'  => $target,
                        'ttl'    => $ttlValue,
                    ];
                    break;

                case 'MX':
                    if (count($rdataParts) < 2) {
                        break;
                    }
                    $priority = (int) $rdataParts[0];
                    $exchange = rtrim($rdataParts[1], '.');
                    if (self::shouldSkipImportRecord($fqdn, $type)) {
                        break;
                    }
                    $records[] = [
                        'domain'   => $domain,
                        'name'     => $relativeName,
                        'type'     => 'MX',
                        'priority' => $priority,
                        'exchange' => $exchange,
                        'ttl'      => $ttlValue,
                    ];
                    break;

                case 'TXT':
                    $txt = implode(' ', $rdataParts);
                    if (strpos($txt, '(') !== false && strpos($txt, ')') === false) {
                        // Multiline TXT, start buffering
                        $inTxtMultiline = true;
                        $txtBuffer      = $txt;
                        $txtCurrentName = $fqdn;
                        $txtCurrentTtl  = $ttlValue;
                        break;
                    }

                    $txtValue = trim($txt);
                    $txtValue = preg_replace('/^\(|\)$/', '', $txtValue);
                    $txtValue = trim($txtValue);
                    if (strlen($txtValue) >= 2 && $txtValue[0] === '"' && substr($txtValue, -1) === '"') {
                        $txtValue = substr($txtValue, 1, -1);
                    }

                    if (self::shouldSkipImportRecord($fqdn, $type)) {
                        break;
                    }

                    $records[] = [
                        'domain'  => $domain,
                        'name'    => $relativeName,
                        'type'    => 'TXT',
                        'txtdata' => $txtValue,
                        'ttl'     => $ttlValue,
                    ];
                    break;

                case 'SRV':
                    if (count($rdataParts) < 4) {
                        break;
                    }
                    $priority = (int) $rdataParts[0];
                    $weight   = (int) $rdataParts[1];
                    $port     = (int) $rdataParts[2];
                    $target   = rtrim($rdataParts[3], '.');

                    if (self::shouldSkipImportRecord($fqdn, $type)) {
                        break;
                    }

                    $records[] = [
                        'domain'   => $domain,
                        'name'     => $relativeName,
                        'type'     => 'SRV',
                        'priority' => $priority,
                        'weight'   => $weight,
                        'port'     => $port,
                        'target'   => $target,
                        'ttl'      => $ttlValue,
                    ];
                    break;

                default:
                    // Unsupported type, ignore
                    break;
            }
        }

        return $records;
    }

    /**
     * Import a zone file into cPanel.
     *
     * @param array  $cpanelConfig {
     *     @var string      $host       cPanel URL, e.g. "https://example.com:2083"
     *     @var string      $username   cPanel username
     *     @var string|null $password   cPanel password (optional if using token)
     *     @var string|null $api_token  cPanel API token (optional)
     *     @var bool        $verify_ssl Whether to verify SSL certificates
     * }
     * @param string $zoneFilePath Absolute path to the zone file
     * @return array<string,mixed>
     */
    public static function importZoneIntoCpanel(array $cpanelConfig, $zoneFilePath)
    {
        $result = [
            'zone_file' => $zoneFilePath,
            'imported'  => 0,
            'results'   => [],
            'error'     => null,
        ];

        try {
            $records = self::parseBindZoneFile($zoneFilePath);
        } catch (Throwable $e) {
            $result['error'] = $e->getMessage();
            return $result;
        }

        $client = new CpanelDnsClient(
            $cpanelConfig['host'],
            $cpanelConfig['username'],
            isset($cpanelConfig['password']) ? $cpanelConfig['password'] : null,
            isset($cpanelConfig['api_token']) ? $cpanelConfig['api_token'] : null,
            isset($cpanelConfig['verify_ssl']) ? (bool) $cpanelConfig['verify_ssl'] : true
        );

        $results = [];

        if (!empty($records)) {
            foreach ($records as $index => $record) {
                $response = $client->addZoneRecord($record);

                $results[] = [
                    'index'   => $index,
                    'record'  => $record,
                    'success' => $response['success'],
                    'status'  => $response['status'],
                    'message' => $response['message'],
                ];
            }
        }

        $result['imported'] = count($records);
        $result['results']  = $results;

        return $result;
    }
}

