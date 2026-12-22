# Security policy

## Reporting a vulnerability

Please report security problems privately through GitHub's private vulnerability reporting: open the **Security** tab of this repository and choose **Report a vulnerability**. Do not open a public issue for a security problem.

Include the affected version, the steps to reproduce, and what an attacker could do. You will get an acknowledgement within 5 working days and a first assessment within 10 working days.

## Supported versions

| Version | Supported |
| --- | --- |
| 0.1.x | Yes, until 0.2.0 is released plus 90 days |

Releases built on this starter run Laravel 13, which receives security fixes until March 17, 2028.

## Disclosure

Fixes are released as a patch version with an advisory that lists the affected versions, the impact and the update steps. Reporters are credited unless they ask not to be. Because each application generated from this starter is a separate repository, a starter fix is followed by a patch release in every affected application.

## Scope notes for operators

Each operator is responsible for their hosting account, local rules, customer notices and retention choices. Keep `.env`, `storage/` and backups outside the web root, keep `APP_DEBUG=false` in production, and store the `APP_KEY` separately from backups.
