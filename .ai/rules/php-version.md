---
paths:
  - '**/*.php'
  - 'composer.json'
---

# PHP version

Workspace requires PHP 8.3: `composer.json` has `"php": "^8.3"`, `config.platform.php` is `8.3`, and the Docker image and CI use it. Snipe-IT itself still supports 8.2, so guidance or comments that come from upstream may say 8.2.

- Do not use syntax or packages that need PHP 8.4 or later (property hooks, asymmetric visibility). On 8.3 they are a parse error, and the failure shows up far from the file that causes it.
- PHP 8.3 features are fine in our own code. In code meant to be contributed to Snipe-IT, stay within 8.2.
