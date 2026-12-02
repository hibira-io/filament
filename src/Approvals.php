<?php

namespace Hibira\Filament;

use Illuminate\Support\Facades\Http;
use Pusher\Pusher;
use RuntimeException;

/**
 * Hibira's hosted approvals API (/apps/APP_ID/approvals), signed with the
 * app's key and secret. Hibira hosts the page where the approver answers.
 */
class Approvals
{
    /**
     * Asks for a decision. Returns the approval: approval_id, url, status
     * (pending, approved, rejected or expired) and the rest.
     *
     * @param  array<string, mixed>  $request  title, details, options, channel, approvers, quorum, expires_in_minutes…
     * @return array<string, mixed>
     */
    public function request(array $request): array
    {
        return $this->call('POST', '/approvals', body: $request);
    }

    /** @return array<string, mixed> */
    public function get(string $id): array
    {
        return $this->call('GET', '/approvals/'.rawurlencode($id));
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    protected function call(string $method, string $resource, ?array $body = null): array
    {
        $config = config('hibira');
        $appId = (string) ($config['app_id'] ?? '');
        $key = (string) ($config['key'] ?? '');
        $secret = (string) ($config['secret'] ?? '');

        if ($appId === '' || $key === '' || $secret === '') {
            throw new RuntimeException('Hibira approvals: HIBIRA_APP_ID, HIBIRA_APP_KEY and HIBIRA_APP_SECRET are required.');
        }

        $scheme = $config['scheme'] ?? 'https';
        $port = (int) ($config['port'] ?? ($scheme === 'https' ? 443 : 80));
        $base = $scheme.'://'.($config['host'] ?? 'ws.hibira.io')
            .(($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80) ? '' : ':'.$port);

        $path = '/apps/'.rawurlencode($appId).$resource;
        $json = $body === null ? null : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $query = $json === null ? [] : ['body_md5' => md5($json)];
        $signed = Pusher::build_auth_query_params($key, $secret, $method, $path, $query);

        $request = Http::timeout(15)->acceptJson()->withUserAgent('hibira-filament');
        $url = $base.$path.'?'.http_build_query($signed);

        $response = $json === null
            ? $request->send($method, $url)
            : $request->withBody($json, 'application/json')->send($method, $url);

        if ($response->failed()) {
            throw new RuntimeException('Hibira approvals: '.$response->status().' '.($response->json('error') ?? $response->body()));
        }

        return (array) $response->json();
    }
}
