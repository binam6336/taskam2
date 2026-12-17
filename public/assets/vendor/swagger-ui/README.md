# Swagger UI distribution

- Swagger UI source: `swagger-api/swagger-ui`, tag `v5.36.0`.
- DOMPurify pinned to `3.5.1` (including transitive copies).
- `@swagger-api/apidom-reference` uses patched `minimatch 11.0.13`.
- The upstream ready-made `5.36.0` bundle contained DOMPurify `3.4.17`, so this bundle was rebuilt from source; it is not an unmodified npm dist file.
- Build with Node 20+ and npm: `sh bin/build-swagger-ui.sh` from the repository root. Host deployment needs neither Node nor npm.
- Exact build package manifests and lockfile: `bin/vendor/swagger-ui/`.
- Source archive hash, production package versions/integrities and deployed bundle hash: `build-info.json`.
- Upstream stylesheet is from `swagger-ui-dist 5.36.0`; bundle and stylesheet keep existing public filenames and the current Karlix Swagger initializer.
- Upstream licenses: `LICENSE` and `swagger-ui-bundle.js.LICENSE.txt`.

Validation on 2026-12-17: npm audit of the source production dependency graph reports zero advisories. This statement does not cover its development-only build dependencies, other Karlix JavaScript bundles, or future advisories.
