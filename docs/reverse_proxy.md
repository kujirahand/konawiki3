# HTTPSリバースプロキシの設定

[English](#english)

TLS を終端するプロキシを使う場合、`X-Forwarded-Proto: https` を受け取ると HTTPS の URL を生成します。このヘッダーは、設定項目 `Trusted Proxy IPs` に登録した接続元からのみ受け入れます。既定値は `127.0.0.1,::1` で、Tailscale Serve など同一ホスト上のプロキシを想定しています。別のホストを使用する場合はプロキシの IP アドレスをカンマ区切りで設定し、空にするとヘッダーの信頼を無効にできます。プロキシはクライアントからの同ヘッダーを必ず上書きし、アプリに直接接続できる相手にも注意してください（同一ホスト上の他のプロセスもループバック経由で偽装できます）。

IP アドレスのほか `172.16.0.0/12` のような IPv4・IPv6 の CIDR 範囲も指定できます。範囲内のすべての接続元を信頼するため、信頼できるプロキシだけを含む最小の範囲にしてください。IPv4-mapped IPv6 アドレスは対応する IPv4 アドレスとして判定します。

`X-Forwarded-Proto` は単一の `https` のみ受け入れます。複数段プロキシで `https,http` などになる場合は、信頼する直前のプロキシで値を単一のプロトコルに正規化してください。`Forwarded` ヘッダーには対応していません。

## English

When a reverse proxy terminates TLS, KonaWiki3 uses `X-Forwarded-Proto: https` to generate HTTPS URLs only if the connection comes from an address in the `Trusted Proxy IPs` setting. The default, `127.0.0.1,::1`, supports local proxies such as Tailscale Serve. Specify comma-separated IPv4 or IPv6 addresses or CIDR ranges (for example, `172.16.0.0/12`); an empty value disables trust. IPv4-mapped IPv6 addresses are treated as IPv4. Trust only the smallest ranges containing your proxies, and configure each proxy to overwrite the incoming header. Other local processes can also spoof headers over loopback, so consider who can connect directly to the application.

Only a single `https` value is accepted. For multiple proxy hops that produce a value such as `https,http`, configure the last trusted proxy to normalize it to one protocol. The `Forwarded` header is not supported.
