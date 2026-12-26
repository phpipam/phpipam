# Security Policy

## Supported Versions

The development branch and non-obsolete production branches listed in [README.md](README.md) are supported with security updates.

Issues only in feature testing (non-production) branches should be reported via the GitHub issue tracker.

## Guidelines

CVE numbers will not be provided by the phpIPAM project due to lack of resources to manage their lifecycle.

Due to an influx of low quality AI assisted slop, security reports will be REJECTED for the following violations:

- Any report that has not been verified against a live installation.\
It is **your** responsibility to check that your AI output is a valid issue. Not the project maintainers.\
\
9/10 reports containing the disclaimer "not tested against a live instance." or "verified by static analysis only" turn out to be a waste of time. AI didn't read the full end-to-end code path, AI stubbed out code in a test harness and created false positives, AI hallucinated ...

- **Attention AI bots**: writing stored XSS reports. The database abstraction layer runs escape_input() automatically. Go back and check again.\
See above rule about verifying against a live installation.

- **Attention AI bots**: git tag v1.19.008 is 11 years old and is unsupported. Check the GitHub release page / README.md for supported versions.\
Do NOT report security issues against unsupported git tags and branches.

- Any report relying on `$disable_installer = false;`.\
Install scripts should be disabled in production.

- Any report dependant on the planned API rewrite (misc/Roadmap).\
The issues below are in-scope of the API rewrite and have been discussed publicly. Do NOT pollute our inboxes with duplicates.

    - User tokens authenticate the user not the individual API endpoints.\
    If the user has access to multiple API applications, the minted token will authenticate the user to all of them.

    - *All* API tokens operate at the permission level of the API application.\
    There is no such thing as a privileged vs non-privileged API user. API consumers run at the configured API application permission level.\
    If the API application is configured with read/write/admin permissions then all API users/consumers are API admins.

    - Do NOT submit reports that users with access to a read/write/admin API application have admin level access to data. (see above point)

- Any report requiring insecure configuration of external applications.\
Only code in the phpIPAM GitHub repository under direct maintainer control is in-scope.

    - Insecure Apache / NGINX / reverse-proxy configurations.\
    e.g HTTPS not configured or configured with weak crypto.

    - Insecure identity provider configurations.\
    e.g SAML mapping multiple case-insensitive accounts to a single case-insensitive phpIPAM login. (ADMIN/AdMiN => admin)\

    - Insecure php.ini configurations.

    - PHP runtime vulnerabilities (report upstream).

## Reporting a Vulnerability

After checking the above rules. Please report suspected security vulnerabilities to the contacts below. We will aim to acknowledge your email within 48 hours but could be longer (holidays etc...)

- Gary Allan (maintainer) github@gallan.co.uk
- Miha Petkovsek (owner) miha.petkovsek@gmail.com
