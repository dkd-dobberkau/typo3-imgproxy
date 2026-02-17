# TYPO3 imgproxy Extension

Delegates TYPO3 image processing to an external [imgproxy](https://imgproxy.net/) service. Enables slim Docker images without GraphicsMagick/ImageMagick for Kubernetes HA setups.

## How it works

This extension registers a custom FAL processor (`ImgproxyProcessor`) that intercepts image processing tasks **before** the default `LocalImageProcessor`. Instead of using local GraphicsMagick/ImageMagick binaries, it sends images to an imgproxy service via HTTP for processing.

```
TYPO3 FAL Pipeline
  ProcessorRegistry
    ├─► ImgproxyProcessor  → HTTP to imgproxy
    └─► LocalImageProcessor (fallback)
```

When imgproxy is unavailable, the extension falls back to the local processor (configurable).

## Requirements

- TYPO3 v13.4+ or v14.x
- PHP 8.2+
- An imgproxy instance (self-hosted or SaaS)

## Installation

```bash
composer require dkd/imgproxy
```

## Configuration

Configure via **Admin Tools > Settings > Extension Configuration > imgproxy** or environment variables:

| Setting | Env Var | Default | Description |
|---------|---------|---------|-------------|
| `imgproxyUrl` | `IMGPROXY_URL` | `http://imgproxy:8080` | imgproxy service URL |
| `imgproxyKey` | `IMGPROXY_KEY` | *(empty)* | HMAC key for URL signing (hex) |
| `imgproxySalt` | `IMGPROXY_SALT` | *(empty)* | HMAC salt for URL signing (hex) |
| `timeout` | - | `10` | HTTP timeout in seconds |
| `fallbackToLocal` | - | `true` | Fall back to local processor on error |
| `sourceUrlPrefix` | `IMGPROXY_SOURCE_PREFIX` | `local:///` | How imgproxy accesses source files |
| `sourceBasePath` | - | *(TYPO3 public path)* | Local path prefix to replace |

### Source file access

imgproxy needs access to the original images. Configure `sourceUrlPrefix` based on your setup:

| Setup | Prefix | Description |
|-------|--------|-------------|
| Shared volume (K8s PVC) | `local:///` | imgproxy mounts the same volume |
| HTTP | `http://typo3-web/` | imgproxy fetches files via HTTP |
| S3 | `s3://bucket/` | Both services access S3 |

### URL signing

For production, enable URL signing to prevent unauthorized use of your imgproxy instance:

```bash
# Generate key and salt
echo $(xxd -g 2 -l 64 -p /dev/random | tr -d '\n')
echo $(xxd -g 2 -l 64 -p /dev/random | tr -d '\n')
```

Set the generated values as `IMGPROXY_KEY` and `IMGPROXY_SALT` in both imgproxy and this extension.

## Kubernetes deployment example

```yaml
apiVersion: apps/v1
kind: Deployment
metadata:
  name: typo3
spec:
  template:
    spec:
      containers:
        - name: typo3
          image: ghcr.io/typo3/base:8.3-nginx-slim
          env:
            - name: IMGPROXY_URL
              value: "http://localhost:8080"
        - name: imgproxy
          image: darthsim/imgproxy:latest
          ports:
            - containerPort: 8080
          env:
            - name: IMGPROXY_LOCAL_FILESYSTEM_ROOT
              value: /data
          volumeMounts:
            - name: fileadmin
              mountPath: /data
      volumes:
        - name: fileadmin
          persistentVolumeClaim:
            claimName: typo3-fileadmin
```

## docker-compose example

```yaml
services:
  typo3:
    image: ghcr.io/typo3/base:8.3-nginx
    environment:
      IMGPROXY_URL: http://imgproxy:8080
    volumes:
      - fileadmin:/var/www/html/public/fileadmin

  imgproxy:
    image: darthsim/imgproxy:latest
    environment:
      IMGPROXY_LOCAL_FILESYSTEM_ROOT: /data
    volumes:
      - fileadmin:/data

volumes:
  fileadmin:
```

## License

GPL-2.0-or-later
