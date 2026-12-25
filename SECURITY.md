# Security Policy

## Supported versions

| Version | Supported |
| ------- | --------- |
| 1.x     | yes       |

## Reporting a vulnerability

Please do not open a public issue for a security problem.

Report it privately through GitHub: open the **Security** tab of this repository and choose **Report a vulnerability**. That opens a private advisory that only the maintainers can see.

Please include:

- the gateway and the operation involved (for example `createPayment` on Kashier)
- the package version, and the PHP and Laravel versions you run
- what an attacker can do with the flaw, and the steps to reproduce it
- any log lines or payloads, with secrets and customer data removed

You will get an answer within 7 days. If the report is accepted, the fix ships as a patch release and the advisory is published once users have had time to upgrade.

## Scope

Signature and HMAC verification, webhook handling, and anything that could let a request be replayed, forged, or charged twice are in scope. Misconfigured merchant credentials in an application that uses the package are not.
