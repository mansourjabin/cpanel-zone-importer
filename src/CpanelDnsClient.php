<?php

/**
 * Simple cPanel DNS client using API2 (and optional UAPI helper).
 *
 * This class is dependency-free (no Composer required).
 *
 * Authentication:
 * - Recommended: Use API Token (create in cPanel -> Security -> API Tokens)
 * - Alternative: Use username + password (less secure)
 */
class CpanelDnsClient
{
    /**
     * Base URL of cPanel, e.g. "https://example.com:2083"
     *
     * @var string
     */
    protected $host;

    /**
     * cPanel username.
     *
     * @var string
     */
    protected $username;

    /**
     * cPanel password (optional if you use API token).
     *
     * @var string|null
     */
    protected $password;

    /**
     * cPanel API token (preferred).
     *
     * @var string|null
     */
    protected $apiToken;

    /**
     * Whether to verify SSL certificate/hostname.
     *
     * @var bool
     */
    protected $verifySsl = true;

    /**
     * @param string      $host      cPanel URL with scheme and port, e.g. "https://example.com:2083"
     * @param string      $username  cPanel username
     * @param string|null $password  cPanel password (if not using token)
     * @param string|null $apiToken  cPanel API token (recommended)
     * @param bool        $verifySsl Verify SSL certificate/hostname (set false only in dev)
     */
    public function __construct($host, $username, $password = null, $apiToken = null, $verifySsl = true)
    {
        $this->host      = rtrim($host, '/');
        $this->username  = $username;
        $this->password  = $password;
        $this->apiToken  = $apiToken;
        $this->verifySsl = (bool) $verifySsl;
    }

    /**
     * Add a DNS record.
     *
     * This implementation uses the legacy cPanel API2 ZoneEdit.add_zone_record,
     * which is widely available even on servers that do not have the UAPI
     * ZoneEdit module installed.
     *
     * @param array $params
     * @return array{success:bool,status:int,message:?string,raw:array<string,mixed>}
     */
    public function addZoneRecord(array $params)
    {
        return $this->api2('ZoneEdit', 'add_zone_record', $params);
    }

    /**
     * Low-level UAPI call wrapper.
     *
     * @param string $module
     * @param string $function
     * @param array  $params
     * @return array{success:bool,status:int,message:?string,raw:array<string,mixed>}
     */
    public function uapi($module, $function, array $params = [])
    {
        $endpoint = sprintf(
            '%s/execute/%s/%s',
            $this->host,
            rawurlencode($module),
            rawurlencode($function)
        );

        $headers = [
            'Accept: application/json',
        ];

        if (!empty($this->apiToken)) {
            // API Token authentication
            $headers[] = 'Authorization: cpanel ' . $this->username . ':' . $this->apiToken;
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $endpoint,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($params),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
        ]);

        if (empty($this->apiToken) && !empty($this->password)) {
            curl_setopt($ch, CURLOPT_USERPWD, $this->username . ':' . $this->password);
        }

        $responseBody = curl_exec($ch);
        $curlErrNo    = curl_errno($ch);
        $curlError    = curl_error($ch);
        $httpCode     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($curlErrNo !== 0) {
            return [
                'success' => false,
                'status'  => 0,
                'message' => 'cURL error: ' . $curlError,
                'raw'     => [],
            ];
        }

        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            return [
                'success' => false,
                'status'  => $httpCode,
                'message' => 'Invalid JSON response from cPanel.',
                'raw'     => [],
            ];
        }

        // UAPI responses usually contain "status" and "errors" fields
        $status  = isset($decoded['status']) ? (int) $decoded['status'] : $httpCode;
        $success = $status === 1;
        $message = null;

        if (!$success) {
            if (!empty($decoded['errors']) && is_array($decoded['errors'])) {
                $message = implode(' | ', array_map('strval', $decoded['errors']));
            } elseif (!empty($decoded['error'])) {
                $message = (string) $decoded['error'];
            } else {
                $message = 'Unknown error from cPanel.';
            }
        }

        return [
            'success' => $success,
            'status'  => $status,
            'message' => $message,
            'raw'     => $decoded,
        ];
    }

    /**
     * Low-level cPanel API2 wrapper (json-api/cpanel).
     *
     * @param string $module
     * @param string $function
     * @param array  $params
     * @return array{success:bool,status:int,message:?string,raw:array<string,mixed>}
     */
    public function api2($module, $function, array $params = [])
    {
        $baseEndpoint = sprintf(
            '%s/json-api/cpanel',
            $this->host
        );

        $query = array_merge(
            $params,
            [
                'cpanel_jsonapi_user'       => $this->username,
                'cpanel_jsonapi_apiversion' => 2,
                'cpanel_jsonapi_module'     => $module,
                'cpanel_jsonapi_func'       => $function,
            ]
        );

        $endpoint = $baseEndpoint . '?' . http_build_query($query);

        $headers = [
            'Accept: application/json',
        ];

        if (!empty($this->apiToken)) {
            // API Token authentication
            $headers[] = 'Authorization: cpanel ' . $this->username . ':' . $this->apiToken;
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $endpoint,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
        ]);

        if (empty($this->apiToken) && !empty($this->password)) {
            curl_setopt($ch, CURLOPT_USERPWD, $this->username . ':' . $this->password);
        }

        $responseBody = curl_exec($ch);
        $curlErrNo    = curl_errno($ch);
        $curlError    = curl_error($ch);
        curl_close($ch);

        if ($curlErrNo !== 0) {
            return [
                'success' => false,
                'status'  => 0,
                'message' => 'cURL error: ' . $curlError,
                'raw'     => [],
            ];
        }

        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            return [
                'success' => false,
                'status'  => 0,
                'message' => 'Invalid JSON response from cPanel (API2).',
                'raw'     => [],
            ];
        }

        $status  = 0;
        $success = false;
        $message = null;

        if (isset($decoded['cpanelresult'])) {
            $res = $decoded['cpanelresult'];

            if (!empty($res['error'])) {
                $message = (string) $res['error'];
                $status  = 0;
                $success = false;
            } else {
                $status  = 1;
                $success = true;

                if (!empty($res['data']) && is_array($res['data'])) {
                    foreach ($res['data'] as $row) {
                        if (isset($row['result']) && (int) $row['result'] !== 1) {
                            $success = false;
                            $status  = (int) $row['result'];
                            if (!empty($row['reason'])) {
                                $message = (string) $row['reason'];
                            }
                            break;
                        }
                    }
                }
            }
        } else {
            $message = 'Unexpected API2 response structure.';
        }

        return [
            'success' => $success,
            'status'  => $status,
            'message' => $message,
            'raw'     => $decoded,
        ];
    }
}

