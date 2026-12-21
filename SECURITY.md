# Security Policy

## How to report a vulnerability

### Current status: private vulnerability reporting is not enabled

Checked on 21 December 2026 on this repository, from the owner's signed-in session:

- Repository Settings, then Advanced Security: the "Private vulnerability reporting" row shows an **Enable** button, which means the feature is currently off.
- The Security and quality overview lists "Private vulnerability reporting" as **Disabled**.
- The Advisories page shows no "Report a vulnerability" button, which is consistent with the feature being off.
- Repository security advisories themselves are enabled. That is a separate feature and it does not open a reporting route for visitors.

Re-check Settings, then Advanced Security, before relying on either state.

Until private vulnerability reporting is enabled, the "Report a vulnerability" button described in GitHub's documentation does not appear on this repository, and there is no private form to submit.

### What to do today

Open an issue that asks for a private channel and contains nothing else. Say that you have a security report and want a private route for it. Do not include the vulnerability, the affected path, a proof of concept, a payload or a screenshot in that issue.

The owner will reply with a private route and the report continues there. The issue asking for the channel stays open only until that route exists.

### What happens once private vulnerability reporting is enabled

The owner intends to enable it. When it is on:

1. Open the repository's **Security and quality** tab.
2. Click **Report a vulnerability**.
3. Read the security policy shown above the form, then fill in the summary, the details, a proof of concept and the impact.
4. Submit. GitHub creates a draft security advisory in this repository and notifies the maintainers.

### Who can see a report

As GitHub documents it for repository security advisories: repository owners, organization owners, security managers and users with the admin role can access all security advisories for the repository, and they can add collaborators to one. A privately reported vulnerability adds the reporter as a collaborator on the draft advisory, with write permissions to that advisory, so the reporter can see it.

A report is therefore visible to the repository owner and anyone with admin permissions on the repository, to the reporter, and to anyone the owner adds as a collaborator on that advisory. It is not published to the public. Publishing an advisory is a separate step that the owner takes deliberately, and it is agreed with the reporter first.

## What this repository is today

This repository is pre-application. It holds documentation and repository configuration only: no application code, no `composer.json`, no dependencies, no CI workflow, no deployments. That limits what can be attacked here, but it does not make the repository risk-free.

Risks that exist today:

- Documentation that could harm a reader: a link to an unofficial download, a lookalike domain, or an instruction that would expose a credential.
- A secret committed by mistake: a token, password, connection string or `.env` file, in the current tree or in the history.
- Repository configuration that grants more access than intended: collaborators, deploy keys, Actions permissions, webhooks. None are configured today; each is reviewed when it is added.
- Reports about dependencies and about GitHub Actions used by this repository are in scope, including before any are added.

## What will be in scope once the application exists (planned)

When the Laravel application lands, the security surface grows to include:

- Authentication and session handling.
- Authorization and the role boundaries between the application's roles. The role list is settled in the first build phase and is recorded here when it lands.
- The customer status page and its share token, including token guessing, token leakage and access after a link is revoked.
- File upload and file download paths.
- SQL injection through query builders, raw expressions and filters.
- Cross-site scripting in Blade templates.
- Cross-site request forgery and mass assignment.
- Secrets in configuration, logs and error output.
- Dependency and supply-chain problems.

Dependency-related reports are in scope now and later. They are not excluded at any point.

## What to expect

This is a single-maintainer project without a security team and without a paid response commitment. The owner will confirm receipt in the private thread, say whether the report is accepted, and agree a disclosure date with you before anything is published. If a report is declined, the owner will say why.

## Supported versions

No version has been released. The project is pre-release, and fixes are made on `main`. A table of supported versions will be added here at the first release.

## Please do not

- Open a public issue, pull request, discussion or comment that contains vulnerability details.
- Publish a working exploit before a fix ships or before the agreed disclosure date.
- Test against infrastructure you do not own. There is no hosted deployment of this project; do not look for one.
