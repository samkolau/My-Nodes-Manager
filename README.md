# My-Nodes-Manager

A lightweight web manager for Clash/Mihomo proxy nodes. Designed for Padavan subscription consumption.

## Design

- PHP web UI and API; Python handles share-link conversion and YAML validation.
- Node YAML is stored at an installation-time configurable path under the web document root and is intentionally downloadable without login.
- Management UI/API requires an authenticated administrator session.
- Imports append by default and skip duplicates.
- Runtime configuration and credentials live outside the repository in `/etc/my-nodes-manager/`.

## Status

Initial project scaffold. See `docs/INSTALL.md` for the planned installation flow. Protocol conversion support is conservative: unsupported or ambiguous links are reported rather than silently converted.
