<?php
/**
 * Minimal Zabbix JSON-RPC client.
 * Works with Zabbix 6.4+ (Bearer token). For older versions see README note below.
 */
class ZabbixAPI
{
    private string $url;
    private string $token;
    private bool $verifySsl;
    private bool $legacyAuth;

    public function __construct(array $cfg)
    {
        $this->url        = $cfg['url'];
        $this->token      = $cfg['token'];
        $this->verifySsl  = $cfg['verify_ssl'] ?? true;
        // Set 'legacy_auth' => true in config for Zabbix older than 6.4
        $this->legacyAuth = $cfg['legacy_auth'] ?? false;
    }

    public function call(string $method, array $params = [])
    {
        $body = [
            'jsonrpc' => '2.0',
            'method'  => $method,
            'params'  => $params,
            'id'      => 1,
        ];

        $headers = ['Content-Type: application/json-rpc'];

        // apiinfo.version must be called without authentication
        if ($method !== 'apiinfo.version') {
            if ($this->legacyAuth) {
                $body['auth'] = $this->token;
            } else {
                $headers[] = 'Authorization: Bearer ' . $this->token;
            }
        }

        $ch = curl_init($this->url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
            CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
            CURLOPT_HTTPHEADER     => $headers,
        ]);

        $response = curl_exec($ch);
        if ($response === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new Exception('Cannot reach Zabbix: ' . $err);
        }
        curl_close($ch);

        $data = json_decode($response, true);
        if (!is_array($data)) {
            throw new Exception('Invalid response from Zabbix (check the URL).');
        }
        if (isset($data['error'])) {
            throw new Exception($data['error']['message'] . ': ' . ($data['error']['data'] ?? ''));
        }
        return $data['result'];
    }
}
