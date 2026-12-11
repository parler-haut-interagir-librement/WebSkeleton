<!-- phil-dev source-sha256=3d8f83863900a7f7a23a25aee1b10eab4f6e6f7b6ab1660b203ec460db8c48b0 -->
# Assets précompressés

En prod, `asset-map:compile` écrit à côté de chaque fichier compilé ses copies Brotli (`.br`), Zstandard (`.zst`) et
gzip (`.gz`), chacune au niveau le plus fort de son format. Caddy, le serveur Web de FrankenPHP, envoie telle quelle la
copie que la requête accepte, au lieu de compresser le fichier de nouveau à chaque requête. Brotli au plus fort donne
environ un cinquième de moins que gzip à son niveau par défaut ; Zstandard donne un peu plus que Brotli et se
décompresse le plus vite.

## Le build

`config/packages/asset_mapper.yaml` liste les trois formats sous `when@prod` :

```yaml
when@prod:
    framework:
        asset_mapper:
            precompress:
                formats: [brotli, zstandard, gzip]
```

Avec les formats listés, une commande absente arrête `asset-map:compile` sur une erreur. Sans la liste, AssetMapper
prend chaque format que le système prend en charge et ne journalise qu'un avertissement pour les autres : un build vert
pourrait livrer des assets sans leur copie Brotli.

| Format | Écrit par | Installé |
|---|---|---|
| Brotli, `.br` | la commande `brotli` | `apt-get install brotli`, `brew install brotli` |
| Zstandard, `.zst` | la commande `zstd` | `apt-get install zstd`, `brew install zstd` |
| gzip, `.gz` | `ext-zlib` | avec PHP |

AssetMapper lance les deux commandes par `symfony/process`, que `composer.json` exige donc hors de `require-dev`. Les
extensions `ext-brotli` et `ext-zstd`, quand elles sont installées, prennent la place des commandes.
`docker/Dockerfile` installe les deux commandes ; `castor go-prod` compile aussi les assets, alors un poste de travail
en a besoin également.

Les extensions compressées sont celles de `CompressorInterface::DEFAULT_EXTENSIONS` : scripts, feuilles de style, JSON,
SVG, texte et polices autres que WOFF2. Les images et les polices WOFF2 sont déjà compressées et restent telles
quelles.

Un déploiement copie tout le répertoire `public/assets/` : un filtre qui ne garde que `*.js` et `*.css` laisse les
copies derrière.

## Le serveur Web

`docker/Caddyfile` remplace le Caddyfile de l'image FrankenPHP. Une requête sous `/assets/` pour un fichier qui existe
sur le disque va à `file_server` :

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

Quand la requête accepte plusieurs encodages, l'ordre de `precompressed` décide : Brotli, puis Zstandard, puis gzip.
Une requête qui n'en accepte aucun reçoit le fichier lui-même. Toute autre requête va à `php_server`, dont `encode`
compresse les réponses à la volée. En dev, aucun fichier n'est compilé, et AssetMapper sert les assets par PHP.

Un autre serveur Web demande le même réglage, comme `gzip_static on` dans nginx et `brotli_static on` avec le module
`ngx_brotli`.

## La vérification

```bash
castor assets:precompressed
```

La tâche compile les assets pour la prod, puis échoue quand un fichier `.js` ou `.css` de `public/assets/` n'a pas
l'une de ses trois copies, ou quand aucun de ces fichiers n'a été compilé. Elle retire `public/assets/` ensuite, sauf si
le répertoire était déjà là. La tâche `assets` de l'intégration continue installe `brotli` et `zstd`, puis la lance.

## Vérifier avec curl

Compilez les assets dans le conteneur, puis demandez un fichier avec chaque encodage :

```bash
castor up
docker compose exec php bin/console asset-map:compile --env=prod
file=$(cd public && ls assets/app-*.js)
for encoding in 'br, zstd, gzip' 'zstd, gzip' 'gzip' 'identity'; do
    curl --insecure --silent --output /dev/null --dump-header - -H "Accept-Encoding: $encoding" "https://localhost/$file" \
        | grep -i -E '^(content-encoding|content-length|vary)'
done
```

`--insecure` accepte le certificat local de Caddy, sur `localhost` seulement. Les réponses :

| `Accept-Encoding` | `Content-Encoding` |
|---|---|
| `br, zstd, gzip` | `br` |
| `zstd, gzip` | `zstd` |
| `gzip` | `gzip` |
| `identity` | aucun : le fichier lui-même |

Chaque réponse porte `Vary: Accept-Encoding` : un cache partagé garde une copie par encodage. Un `Content-Length` qui
diminue d'une ligne à l'autre montre que les copies sont envoyées telles quelles. `rm -rf public/assets` ramène le
poste de travail aux assets du dev.

## Derrière un mandataire

`framework.trusted_proxies` lit `SYMFONY_TRUSTED_PROXIES`, que le gabarit laisse vide : aucun mandataire n'est de
confiance et les en-têtes `X-Forwarded-*` sont ignorés, ce qui est juste tant que FrankenPHP fait face aux clients.
Derrière un répartiteur de charge ou un CDN qui termine TLS, réglez `SYMFONY_TRUSTED_PROXIES` sur ses adresses, ou sur
`REMOTE_ADDR` quand seul le mandataire joint le serveur ; sans ça, l'application voit l'adresse du mandataire et croit
la requête venue en HTTP. Les en-têtes de confiance sont alors `X-Forwarded-For`, `X-Forwarded-Port` et
`X-Forwarded-Proto` (`SYMFONY_TRUSTED_HEADERS`) ; `X-Forwarded-Host` est laissé de côté, alors l'hôte reste celui que
nomme la requête. Un CDN placé devant transmet `Accept-Encoding` et garde `Vary: Accept-Encoding`, sinon il envoie la
même copie à chaque client.
