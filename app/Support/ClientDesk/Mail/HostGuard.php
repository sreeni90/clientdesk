<?php

namespace App\Support\ClientDesk\Mail;

/**
 * Refuses mail servers on private, loopback or reserved addresses, so a
 * workspace manager cannot use the sync form to probe the server's own
 * network. The operator can allow them for a mail server on the same host.
 */
class HostGuard
{
    public static function check(string $host): void
    {
        $host = trim($host, "[] \t");
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        if ($ips === []) {
            throw new MailSyncException('host_not_found');
        }

        if (config('clientdesk.mail_sync.allow_private_hosts')) {
            return;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new MailSyncException('private_host');
            }
        }
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $ips = @gethostbynamel($host) ?: [];
        $v6 = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($v6 as $record) {
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }
}
