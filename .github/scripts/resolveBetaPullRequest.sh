#!/bin/sh
# Usage: resolveBetaPullRequest.sh <pr_number>
# Prints the head SHA of an open pull request whose head branch lives in this
# repository (GH_REPO). Fails for closed pull requests and for pull requests
# from forks, whose code must never run in the beta release workflow.

set -eu

pr_number=${1:-}

if ! echo "$pr_number" | grep -qE '^[1-9][0-9]*$' || [ -z "${GH_REPO:-}" ]; then
  echo "Usage: GH_REPO=<owner/repo> $0 <pr_number>" >&2
  exit 1
fi

pr_info=$(gh api "repos/${GH_REPO}/pulls/${pr_number}" \
  --jq '[.state, .head.sha, (.head.repo.full_name // "a deleted repository"), .base.repo.full_name] | @tsv')

state=$(printf '%s\n' "$pr_info" | cut -f1)
head_sha=$(printf '%s\n' "$pr_info" | cut -f2)
head_repo=$(printf '%s\n' "$pr_info" | cut -f3)
base_repo=$(printf '%s\n' "$pr_info" | cut -f4)

if [ "$state" != "open" ]; then
  echo "::error::PR #${pr_number} is ${state:-missing}. Betas can only be built from open pull requests." >&2
  exit 1
fi

if [ "$base_repo" != "$GH_REPO" ] || [ "$head_repo" != "$base_repo" ]; then
  echo "::error::PR #${pr_number} comes from ${head_repo}, not ${GH_REPO}. Betas can only be built from pull requests opened from a branch of this repository." >&2
  exit 1
fi

if ! echo "$head_sha" | grep -qE '^[0-9a-f]{40}$'; then
  echo "::error::PR #${pr_number} has an invalid head SHA (${head_sha})." >&2
  exit 1
fi

echo "$head_sha"
