# Precompressed assets

In prod, `asset-map:compile` writes beside each compiled file its Brotli (`.br`), Zstandard (`.zst`) and gzip (`.gz`)
copies, each at the strongest level of its format. Caddy, the web server of FrankenPHP, sends the copy the request
accepts as it is, instead of compressing the file again on each request. Brotli at its strongest is about a fifth
smaller than gzip at its default level; Zstandard is a little larger than Brotli and the fastest to decompress.

## The build

`config/packages/asset_mapper.yaml` lists the three formats under `when@prod`:

```yaml
when@prod:
    framework:
        asset_mapper:
            precompress:
                formats: [brotli, zstandard, gzip]
```

With the formats listed, a missing command stops `asset-map:compile` with an error. Without the list, AssetMapper
takes every format the system supports and only logs a warning for the others: a green build could ship assets
without their Brotli copy.

| Format | Written by | Installed |
|---|---|---|
| Brotli, `.br` | the `brotli` command | `apt-get install brotli`, `brew install brotli` |
| Zstandard, `.zst` | the `zstd` command | `apt-get install zstd`, `brew install zstd` |
| gzip, `.gz` | `ext-zlib` | with PHP |

AssetMapper runs the two commands through `symfony/process`, which `composer.json` therefore requires outside
`require-dev`. The `ext-brotli` and `ext-zstd` extensions, when installed, take the place of the commands.
`docker/Dockerfile` installs both commands; `castor go-prod` compiles the assets too, so a workstation needs them as
well.

The extensions compressed are those of `CompressorInterface::DEFAULT_EXTENSIONS`: scripts, style sheets, JSON, SVG,
text and fonts other than WOFF2. Images and WOFF2 fonts are already compressed and stay as they are.

A deployment copies the whole `public/assets/` directory: a filter that keeps only `*.js` and `*.css` leaves the
copies behind.

## The web server

`docker/Caddyfile` replaces the Caddyfile of the FrankenPHP image. A request under `/assets/` for a file that exists
on disk goes to `file_server`:

```caddyfile
@compiledAsset {
    path /assets/*
    file
}

handle @compiledAsset {
    file_server {
        precompressed br zstd gzip
    }
}
```

When the request accepts several encodings, the order of `precompressed` decides: Brotli, then Zstandard, then gzip.
A request that accepts none gets the file itself. Every other request goes to `php_server`, whose answers `encode`
compresses on the fly. In dev no file is compiled, and AssetMapper serves the assets through PHP.

Another web server needs the same setting, such as `gzip_static on` in nginx and `brotli_static on` with the
`ngx_brotli` module.

## The check

```bash
castor assets:precompressed
```

The task compiles the assets for prod, then fails when a `.js` or `.css` file of `public/assets/` lacks one of its
three copies, or when no such file was compiled. It removes `public/assets/` afterwards, unless the directory was
there before. The `assets` job of the continuous integration installs `brotli` and `zstd`, then runs it.

## Checking with curl

Compile the assets in the container, then ask for one file with each encoding:

```bash
castor up
docker compose exec php bin/console asset-map:compile --env=prod
file=$(cd public && ls assets/app-*.js)
for encoding in 'br, zstd, gzip' 'zstd, gzip' 'gzip' 'identity'; do
    curl --insecure --silent --output /dev/null --dump-header - -H "Accept-Encoding: $encoding" "https://localhost/$file" \
        | grep -i -E '^(content-encoding|content-length|vary)'
done
```

`--insecure` accepts the local certificate of Caddy, on `localhost` only. The answers:

| `Accept-Encoding` | `Content-Encoding` |
|---|---|
| `br, zstd, gzip` | `br` |
| `zstd, gzip` | `zstd` |
| `gzip` | `gzip` |
| `identity` | none: the file itself |

Each answer carries `Vary: Accept-Encoding`, so a shared cache keeps one copy per encoding. A `Content-Length` that
shrinks from line to line shows the copies are sent as they are. `rm -rf public/assets` brings the workstation back to
the assets of dev.

## Behind a proxy

`framework.trusted_proxies` reads `SYMFONY_TRUSTED_PROXIES`, which the template leaves unset: no proxy is trusted and
the `X-Forwarded-*` headers are ignored, which is right while FrankenPHP faces the clients. Behind a load balancer or
a CDN that ends TLS, set `SYMFONY_TRUSTED_PROXIES` to its addresses, or to `REMOTE_ADDR` when only the proxy reaches
the server; without it, the application sees the address of the proxy and believes the request came over HTTP. The
headers trusted are then `X-Forwarded-For`, `X-Forwarded-Port` and `X-Forwarded-Proto` (`SYMFONY_TRUSTED_HEADERS`);
`X-Forwarded-Host` is left out, so the host stays the one the request names. A CDN in front passes `Accept-Encoding`
on and keeps `Vary: Accept-Encoding`, or it sends the same copy to every client.
