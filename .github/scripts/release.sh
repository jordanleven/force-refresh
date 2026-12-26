#!/bin/sh

# Releases a new production version from master.
#
# A ruleset on master refuses any commit without a successful "Beta Release"
# status, for everyone. The release commit never gets a beta, so this script
# puts it on a temporary branch, sets that status itself, and then pushes
# master and the tag together. If a step is refused, nothing is released and
# the local and remote repositories go back to how they were.

production_branch="master"
status_context="Beta Release"

start_sha=''
release_sha=''
release_tag=''
candidate_branch=''
candidate_pushed=''
release_state='none'

fail() {
  printf "\033[1;31m%s\n\033[0m" "$1"
  exit 1
}

getCurrentBranchName() {
  git branch | sed -n -e 's/^\* \(.*\)/\1/p'
}

getNextVersion() {
  release_kind=$1
  npx changie next "$release_kind"
}

appendUniqueOption() {
  version=$1
  label=$2

  [ -n "$version" ] || return
  [ "$version" = "$option_1_version" ] && return
  [ "$version" = "$option_2_version" ] && return
  [ "$version" = "$option_3_version" ] && return
  [ "$version" = "$option_4_version" ] && return

  if [ -z "$option_1_version" ]; then
    option_1_version=$version
    option_1="${version}  (${label})"
  elif [ -z "$option_2_version" ]; then
    option_2_version=$version
    option_2="${version}  (${label})"
  elif [ -z "$option_3_version" ]; then
    option_3_version=$version
    option_3="${version}  (${label})"
  elif [ -z "$option_4_version" ]; then
    option_4_version=$version
    option_4="${version}  (${label})"
  fi
}

selectReleaseVersion() {
  auto_version=$(getNextVersion auto)
  major_version=$(getNextVersion major)
  minor_version=$(getNextVersion minor)
  patch_version=$(getNextVersion patch)

  option_1_version=''
  option_2_version=''
  option_3_version=''
  option_4_version=''
  option_1=''
  option_2=''
  option_3=''
  option_4=''

  appendUniqueOption "$auto_version" auto
  appendUniqueOption "$major_version" major
  appendUniqueOption "$minor_version" minor
  appendUniqueOption "$patch_version" patch

  if [ -n "$option_4" ]; then
    node "$(dirname "$0")/selectVersion.js" \
      "Select a version to release" \
      "$option_1" \
      "$option_2" \
      "$option_3" \
      "$option_4"
  elif [ -n "$option_3" ]; then
    node "$(dirname "$0")/selectVersion.js" \
      "Select a version to release" \
      "$option_1" \
      "$option_2" \
      "$option_3"
  elif [ -n "$option_2" ]; then
    node "$(dirname "$0")/selectVersion.js" \
      "Select a version to release" \
      "$option_1" \
      "$option_2"
  else
    node "$(dirname "$0")/selectVersion.js" \
      "Select a version to release" \
      "$option_1"
  fi
}

hasUnreleasedFragments() {
  [ -n "$(ls .changes/unreleased/*.yaml 2>/dev/null)" ]
}

hasUnreleasedFeatureFragments() {
  grep -lE '^kind: Feature \((major|minor)\)$' .changes/unreleased/*.yaml >/dev/null 2>&1
}

isMajorOrMinorRelease() {
  case "$1" in
    *.*.0) return 0 ;;
    *) return 1 ;;
  esac
}

prependToChangelog() {
  version=$1
  {
    head -n 4 CHANGELOG.md &&
    cat ".changes/${version}.md" &&
    printf "\n" &&
    tail -n +5 CHANGELOG.md
  } > CHANGELOG.tmp && mv CHANGELOG.tmp CHANGELOG.md
}

# Every step must succeed: a commit that wasn't made must never be tagged.
bumpVersion() {
  version=$1
  node "$(dirname "$0")/dedupeUnreleasedDependencyFragments.js" &&
    npx changie batch "$version" &&
    prependToChangelog "$version" &&
    npm version "$version" --no-git-tag-version &&
    ./.github/scripts/bumpWordPressPluginVersion.sh &&
    git add CHANGELOG.md package.json package-lock.json .changes/ &&
    git commit -m "chore(release): ${version}" &&
    git tag -a "v${version}" -m "v${version}"
}

# Prints the commit a ref points to on the remote, or nothing if it doesn't
# exist. Fails if the remote can't be read.
getRemoteSha() {
  remote_refs=$(git ls-remote origin "$1") || return 1
  printf '%s\n' "$remote_refs" | cut -f1
}

checkReadyToRelease() {
  # Undoing a failed release resets these files, so they must be committed.
  if [ -n "$(git status --porcelain --untracked-files=no)" ] || [ -n "$(git status --porcelain -- .changes)" ]; then
    fail "Commit or discard your local changes before releasing."
  fi

  remote_sha=$(getRemoteSha "refs/heads/${production_branch}") && [ -n "$remote_sha" ] ||
    fail "Unable to read ${production_branch} from GitHub."

  # The release sets the status that master requires, so it must not carry
  # along commits that never had a beta.
  if [ "$remote_sha" != "$(git rev-parse HEAD)" ]; then
    fail "Local ${production_branch} does not match ${production_branch} on GitHub. Pull, or merge your commits through a pull request, before releasing."
  fi

  [ "$(gh api 'repos/{owner}/{repo}' --jq '.permissions.push')" = "true" ] ||
    fail "The GitHub CLI can't write to this repository. Run 'gh auth login' before releasing."
}

checkVersionIsUnused() {
  if git rev-parse -q --verify "refs/tags/${release_tag}" >/dev/null || [ -e ".changes/${next_version}.md" ]; then
    fail "Version ${next_version} already exists locally."
  fi

  remote_tag_sha=$(getRemoteSha "refs/tags/${release_tag}") ||
    fail "Unable to read tags from GitHub."
  [ -z "$remote_tag_sha" ] || fail "Tag ${release_tag} already exists on GitHub."
}

deleteCandidateBranch() {
  candidate_sha=$(getRemoteSha "refs/heads/${candidate_branch}") || return 1
  [ -z "$candidate_sha" ] || git push -q origin --delete "$candidate_branch"
}

undoLocalRelease() {
  git tag -d "$release_tag" >/dev/null 2>&1
  rm -f ".changes/${next_version}.md" CHANGELOG.tmp
  git reset -q --hard "$start_sha"
}

# Runs on every exit, including Ctrl-C.
cleanUp() {
  exit_code=$?
  trap '' INT TERM HUP
  trap - EXIT

  # The push was interrupted or lost its connection, and may have reached
  # GitHub anyway. The tag only lands together with master, so finding it means
  # the release went out. Not finding it proves nothing, since GitHub may still
  # be working on the push.
  if [ "$release_state" = "pushing" ]; then
    if [ "$(getRemoteSha "refs/tags/${release_tag}")" = "$(git rev-parse "refs/tags/${release_tag}")" ]; then
      release_state='released'
      exit_code=0
    else
      release_state='unknown'
    fi
  fi

  if [ -n "$candidate_pushed" ] && ! deleteCandidateBranch; then
    printf "\033[1;33mUnable to delete the temporary branch. Run 'git push origin --delete %s'.\n\033[0m" "$candidate_branch"
  fi

  case "$release_state" in
    prepared)
      if undoLocalRelease; then
        printf "\033[1;31mNothing was released. Your local %s is back to where it was.\n\033[0m" "$production_branch"
      else
        printf "\033[1;31mNothing was released, but your local %s could not be restored. Run 'git reset --hard %s'.\n\033[0m" "$production_branch" "$start_sha"
      fi
      ;;
    unknown)
      printf "\033[1;31mUnable to tell whether %s was released, so nothing was undone locally. Check https://github.com/jordanleven/force-refresh/tags.\n" "$release_tag"
      printf "If it isn't there, run 'git tag -d %s && git reset --hard %s' and release again.\n\033[0m" "$release_tag" "$start_sha"
      ;;
    released)
      printf "\033[1;32mPackage successfully updated and pushed to the remote.\033[0m\n"
      ;;
  esac

  exit "$exit_code"
}

publishRelease() {
  # GitHub only accepts a status for a commit it already has. The branch name
  # must not start with "release--", which runs CI.
  candidate_pushed='yes'
  git push -q --force origin "${release_sha}:refs/heads/${candidate_branch}" ||
    fail "Unable to push the release commit to a temporary branch."

  gh api "repos/{owner}/{repo}/statuses/${release_sha}" \
    -f state=success \
    -f context="$status_context" \
    -f description="Production release ${release_tag}, not a beta." >/dev/null ||
    fail "Unable to set the ${status_context} status on the release commit."

  # The tag starts the production deploy, so it must only land with master.
  release_state='pushing'
  if push_output=$(LC_ALL=C git push --atomic origin \
    "${release_sha}:refs/heads/${production_branch}" \
    "refs/tags/${release_tag}" 2>&1); then
    release_state='released'
  elif echo "$push_output" | grep -qE '! \[(remote )?rejected\]'; then
    release_state='prepared'
  fi
  printf '%s\n' "$push_output"
  [ "$release_state" = "released" ] || fail "The push to ${production_branch} failed."
}

current_branch=$(getCurrentBranchName)

if [ "$current_branch" != "$production_branch" ]; then
  fail "Cannot release while on branch ${current_branch}"
fi

if ! hasUnreleasedFragments; then
  fail "No unreleased changie fragments found. Run 'npm run changelog:new' before releasing."
fi

checkReadyToRelease

selection=$(selectReleaseVersion) || fail "Release was aborted."

next_version=${selection%%  *}
echo "$next_version" | grep -qE '^[0-9]+\.[0-9]+\.[0-9]+$' || fail "Invalid release version '${next_version}'."
release_tag="v${next_version}"
candidate_branch="tmp--release-${release_tag}"

# Again, since anything could have changed while the version menu was open.
checkReadyToRelease
checkVersionIsUnused

# What's New shows feature fragments to admins after each major or minor update.
if isMajorOrMinorRelease "$next_version" && ! hasUnreleasedFeatureFragments; then
  fail "Version ${next_version} is a major or minor release and needs at least one Feature fragment for What's New. Run 'npm run changelog:new' and choose a Feature kind."
fi

printf "\033[37m=====================\033[0m\n"
printf "\033[37m%s\033[0m\n" "Preparing to release version ${next_version}."

start_sha=$(git rev-parse HEAD)
trap cleanUp EXIT
trap 'exit 130' INT TERM HUP

release_state='prepared'
bumpVersion "$next_version" || fail "Unable to prepare version ${next_version}."
release_sha=$(git rev-parse HEAD)

publishRelease
