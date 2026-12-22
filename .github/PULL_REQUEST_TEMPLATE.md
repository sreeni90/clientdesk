## Expected behavior

Before:

After:

## Checklist

- [ ] Tests added or updated for each new policy or flow, including a refused role (403) and a cross-workspace replay (404).
- [ ] `php artisan test` passes; `vendor/bin/pint --test` passes.
- [ ] Shared checks run (S-T01 to S-T10), or a reason given for each one skipped.
- [ ] Schema, hosting, upgrade and backup effects documented.
- [ ] CHANGELOG.md updated.
