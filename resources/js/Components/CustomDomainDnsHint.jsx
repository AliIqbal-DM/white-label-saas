export default function CustomDomainDnsHint({ domain, dnsTarget }) {
    if (!domain) {
        return null;
    }

    return (
        <div className="text-sm text-gray-600">
            <p className="break-all">
                Add a CNAME record: {domain} → {dnsTarget}
            </p>
            <p className="mt-1">
                A root domain (e.g. acme.com) needs an A record pointing to the
                server IP instead.
            </p>
        </div>
    );
}
