# Release checklist

Record the product, tag, source commit, owner, test host, PHP and database versions, date and evidence links.

## Verify the build

- [ ] Run the product workflow and cases from the handbook.
- [ ] Run the shared cases S-T01 through S-T10. Give a written reason for each exclusion.
- [ ] Run automated tests on supported PHP and database targets. Review dependency and license checks.
- [ ] Check workspace isolation, public projections and authenticated downloads.
- [ ] Verify the exact production ZIP on a fresh account. Confirm the installer closes after setup.
- [ ] Verify update, backup and recovery. For a first release, record the absence of an earlier version.
- [ ] Test mail outages and the no-cron configuration. Update known limitations.

## Ship

- [ ] Confirm no blocker is unresolved and record who reviewed the evidence.
- [ ] Update README, installation guide, migration notes, changelog and security policy.
- [ ] Include actual license notices, approved assets and synthetic demo data only.
- [ ] Sign or verify the release tag. Publish the ZIP and its checksum on the release page.
- [ ] Open each published link and repeat the first user workflow from the downloaded archive.
- [ ] Assign someone to collect feedback, triage defects and maintain dependencies.
