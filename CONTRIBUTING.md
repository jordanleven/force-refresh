# Contributing to Force Refresh

To streamline development, a sandbox WordPress environment is available via [Docker]. This will map the Force Refresh plugin directory to the plugins directory on the WordPress image and pre-populate the database with sample data.

To get started, follow the steps below:

## Starting the development environment

1. Download Docker for your Mac or PC.
2. Start the environment by running `docker compose up -d --build` in the project directory. This will build the legacy WordPress images and launch all docker containers. See [docker/README.md](docker/README.md) for version details and for updating an existing installation.

| WordPress Version | QA (7.2) | 7.2 | 6.9.10 | 5.9.19 |
| --- | --- | --- | --- | --- |
| PHP Version | 8.3 | 8.3 | 8.3 | 7.4 |
| Port | 8086 | 8085 | 8084 | 8083 |
| Homepage | [qa.force-refresh.localhost][wpqa] | [wp7.force-refresh.localhost][wp7] | [wp6.force-refresh.localhost][wp6] | [wp5.force-refresh.localhost][wp5] |
| Admin page | [qa.force-refresh.localhost/wp-admin][wpqa-admin] | [wp7.force-refresh.localhost/wp-admin][wp7-admin] | [wp6.force-refresh.localhost/wp-admin][wp6-admin] | [wp5.force-refresh.localhost/wp-admin][wp5-admin] |

## Admin

To log into the WordPress admin, visit the admin page of the and log in with the following development credentials:

**Username**: `force-refresh-dev`

**Password**: `dross_dread_motto1polopony9treacle*SERAGLIO.unctuous8sighted`

## Previewing What's New

Run `npm run dev` (watch mode) or `npm run build:dev`, then open the Force Refresh admin page and choose **Settings → What's New**. Development builds add the unreleased changie fragments to `README.txt` as the next version, and the What's New link shows that version, icons included, exactly as the next release will.

Previewing leaves your saved last-seen version untouched, and it doesn't change `CHANGELOG.md` or the fragments. Restart `npm run dev` or re-run `npm run build:dev` after adding or editing a fragment, since watch mode only rebuilds the scripts. Production builds show the installed version's features instead; run `npm run changelog:build` to drop the unreleased version from `README.txt`.

## Retaking the WordPress.org Screenshots

With the development environment running, retake every plugin directory screenshot with one command:

```sh
npm run update:screenshots
```

It makes a development build, saves the images to `.wordpress-org`, and copies the captions from `screenshots/screenshots.config.ts` into `README.md`. Edit the captions there, not in `README.md`. The site name, dates and scheduled refreshes are made up, and the newest release notes, unreleased changes included, are shown as the installed version. Set `HEADLESS=true` to run it without opening a browser.

## Adding Release Notes

This project uses [changie] to manage release notes.

**When you finish a meaningful change** (feature, fix, dependency update, etc.), create a release note fragment before or alongside your commit:

```sh
npm run changelog:new
```

changie will prompt for a kind and a human-readable description. Commit the resulting `.changes/unreleased/*.yaml` file with your code.

Feature notes appear in the admin's What's New dialog, which uses the first sentence as the title and the rest as the description. changie also asks for an icon to show beside the feature; choose `none` to use the default star.

| Kind | Semver impact |
| --- | --- |
| Feature (major), Changed (major) | major bump |
| Feature (minor), Changed (minor) | minor bump |
| Bug fix, Dependencies & security | patch bump |

Dependencies & security fragments skip the description prompt and always render as "Performance enhancements and bug fixes."

To preview what the release notes and WordPress.org readme will look like before cutting a release, run:

```sh
npm run changelog:preview
```

This generates `README.txt` locally without committing anything. Inspect it, then discard with `git restore README.txt`.

## Cutting a Release

### Beta Release

From a branch of this repository with an open pull request, for testing and previewing release notes:

```sh
npm run release:beta
```

The script checks that your local `HEAD` matches the pull request's head on GitHub, then dispatches the **Release Beta Build** workflow for that pull request and prints the run URL. Maintainers can also run the workflow from the Actions tab and enter the PR number. Pull requests from forks are rejected, since the build runs the pull request's code.

The workflow builds the pull request's head commit, runs linting, unit tests and e2e tests, and only then publishes a GitHub prerelease. Nothing is committed to the branch:

- The version is set on the runner as `<next version>-beta.<PR>.<run number>`, for example `3.3.0-beta.412.7`. It sorts below the final `3.3.0` release, so sites running a beta are offered the release when it ships. The next version comes from the unreleased changie fragments, or is the next patch version when the pull request has none, so every pull request can get a beta.
- The prerelease is tagged on the pull request's head commit, and the pull request keeps only its latest beta. Its betas are deleted when it closes.
- The prerelease shows upcoming release notes (from changie fragments, or a note that there are none) alongside the commit log since the last stable release, and a comment on the pull request links to the download.
- The workflow sets a **Beta Release** status on the head commit so you can see which commit the latest beta was built from. It must be successful before the pull request can merge (see below). A new commit has no status until you release a beta for it.

Branches created before this workflow existed need to be rebased onto `master` first, since the workflow runs the beta scripts from the branch.

### Every Merge Needs a Beta

GitHub refuses any commit on `master` whose **Beta Release** status isn't successful. This applies to everyone, including admins, and to local pushes as well as the merge button. A refused push changes nothing and shows:

```text
remote: error: GH013: Repository rule violations found for refs/heads/master.
remote: - Required status check "Beta Release" is expected.
 ! [remote rejected] master -> master (push declined due to repository rule violations)
```

The message ends in `is expected` when the commit has no beta, `is pending` while one is building, and `is failing` when it didn't complete. To fix it, release a beta from the pull request's branch, wait for it to pass (about 11 minutes), and push again:

```sh
gh pr checkout <PR>
npm run release:beta
```

- Only the last commit you push needs the status, and it must be the exact commit the beta was built from. Rebasing, squashing or amending makes a new commit that needs a new beta, so do that first and release the beta last.
- Dependabot pull requests need a beta too, and another one each time Dependabot rebases them. Combining several updates into one pull request needs only one beta.
- Pull requests from forks can't get a beta. To merge one, push its commits to a branch of this repository and open a pull request from there.
- Betas are deleted when their pull request closes, but the status stays on the commit.

### Production Release

From an up-to-date `master` with no local changes:

```sh
npm run release
```

The script blocks if there are no unreleased fragments, then asks you to choose the next version. A major or minor version needs at least one Feature fragment, since What's New announces it. The release commit doesn't get a beta, so the script pushes it to a temporary branch, sets its **Beta Release** status, and then pushes `master` and the version tag together. If a step is refused, nothing is released, and your local `master` and the temporary branch are cleaned up. If the connection drops during the final push, the script tells you how to check whether the release went out. CI handles the rest.

[Docker]: https://www.docker.com
[changie]: https://changie.dev/
[wp5]: http://wp5.force-refresh.localhost
[wp5-admin]: http://wp5.force-refresh.localhost/wp-admin
[wp6]: http://wp6.force-refresh.localhost
[wp6-admin]: http://wp6.force-refresh.localhost/wp-admin
[wpqa]: http://qa.force-refresh.localhost
[wpqa-admin]: http://qa.force-refresh.localhost/wp-admin
[wp7]: http://wp7.force-refresh.localhost
[wp7-admin]: http://wp7.force-refresh.localhost/wp-admin
