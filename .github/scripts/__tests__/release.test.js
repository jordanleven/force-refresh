/**
 * @jest-environment node
 */
/* eslint-disable */
// Runs release.sh against a local bare repository whose hook refuses master
// the way GitHub's ruleset does. gh, npm, npx and the version picker are stubs,
// so nothing here can reach GitHub.
const { spawnSync } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');

const scriptsDir = path.resolve(__dirname, '..');
const releaseTag = 'v3.2.4';
const candidateBranch = 'tmp--release-v3.2.4';

// Each test starts a dozen or more git processes.
jest.setTimeout(30000);

const baseEnv = {
  ...process.env,
  GIT_AUTHOR_EMAIL: 'test@example.com',
  GIT_AUTHOR_NAME: 'Test',
  GIT_COMMITTER_EMAIL: 'test@example.com',
  GIT_COMMITTER_NAME: 'Test',
  GIT_CONFIG_GLOBAL: '/dev/null',
  GIT_CONFIG_NOSYSTEM: '1',
  REAL_NODE: process.execPath,
};
// Set when the tests run from a git hook, and would redirect every command.
delete baseEnv.GIT_DIR;
delete baseEnv.GIT_INDEX_FILE;
delete baseEnv.GIT_WORK_TREE;

let templateDir;
let tmpDir;
let binDir;
let workDir;
let remoteDir;
let statusFile;
let logFile;
let env;

const writeExecutable = (file, body) => {
  fs.writeFileSync(file, `#!/bin/sh\n${body}\n`);
  fs.chmodSync(file, 0o755);
};
const writeStub = (name, body) => writeExecutable(path.join(binDir, name), body);

const git = (cwd, ...args) => {
  const result = spawnSync('git', args, { cwd, encoding: 'utf8', env });
  if (result.status !== 0) {
    throw new Error(`git ${args.join(' ')} failed: ${result.stderr}`);
  }
  return result.stdout.trim();
};

// The git that stubs of git pass through to.
const findGit = () => spawnSync('sh', ['-c', 'command -v git'], { encoding: 'utf8' }).stdout.trim();

// Runs in its own process group, so a stub can send it a Ctrl-C with
// "kill -INT 0" without stopping the tests.
const release = () => {
  const result = spawnSync('perl', ['-e', 'setpgrp; exec @ARGV', './.github/scripts/release.sh'], { cwd: workDir, encoding: 'utf8', env });
  return { status: result.status, output: result.stdout + result.stderr };
};

const remoteRefs = () => git(remoteDir, 'for-each-ref', '--format=%(refname)').split('\n').filter(Boolean);
const remoteMaster = () => git(remoteDir, 'rev-parse', 'refs/heads/master');
const loggedCalls = () => (fs.existsSync(logFile) ? fs.readFileSync(logFile, 'utf8').trim().split('\n') : []);

const ghStub = (onStatus) => `
  echo "$*" >> "$STUB_LOG"
  case "$2" in
    "repos/{owner}/{repo}") echo true ;;
    repos/{owner}/{repo}/statuses/*) ${onStatus} ;;
    *) exit 2 ;;
  esac`;

// The repositories every test starts from, built once and copied.
beforeAll(() => {
  env = baseEnv;
  templateDir = fs.mkdtempSync(path.join(os.tmpdir(), 'release-template-'));
  const templateWork = path.join(templateDir, 'work');
  const templateRemote = path.join(templateDir, 'remote.git');

  fs.mkdirSync(path.join(templateWork, '.github', 'scripts'), { recursive: true });
  fs.mkdirSync(path.join(templateWork, '.changes', 'unreleased'), { recursive: true });
  ['release.sh', 'bumpWordPressPluginVersion.sh'].forEach((script) => {
    fs.copyFileSync(path.join(scriptsDir, script), path.join(templateWork, '.github', 'scripts', script));
  });
  const files = {
    '.changes/unreleased/fix.yaml': 'kind: Bug fix\n',
    'CHANGELOG.md': '# Changelog\n\nIntro\n\n## 3.2.3\n',
    'filter-force-refresh.php': ' * Version: 3.2.3\n',
    'package-lock.json': '{}\n',
    'package.json': '{ "version": "3.2.3" }\n',
  };
  Object.entries(files).forEach(([file, content]) => fs.writeFileSync(path.join(templateWork, file), content));

  git(templateDir, 'init', '-q', '--bare', templateRemote);
  git(templateWork, 'init', '-q');
  git(templateWork, 'checkout', '-q', '-b', 'master');
  git(templateWork, 'add', '.');
  git(templateWork, 'commit', '-q', '-m', 'chore: Start');
  git(templateWork, 'remote', 'add', 'origin', '../remote.git');
  git(templateWork, 'push', '-q', '-u', 'origin', 'master');

  writeExecutable(path.join(templateRemote, 'hooks', 'update'), `
    [ "$1" = "refs/heads/master" ] || exit 0
    grep -qx "$3" "$STATUS_FILE" && exit 0
    echo 'Required status check "Beta Release" is expected.' >&2
    exit 1`);
});

afterAll(() => {
  fs.rmSync(templateDir, { recursive: true, force: true });
});

beforeEach(() => {
  tmpDir = fs.mkdtempSync(path.join(os.tmpdir(), 'release-script-'));
  binDir = path.join(tmpDir, 'bin');
  workDir = path.join(tmpDir, 'work');
  remoteDir = path.join(tmpDir, 'remote.git');
  statusFile = path.join(tmpDir, 'statuses');
  logFile = path.join(tmpDir, 'calls.log');
  fs.mkdirSync(binDir);
  fs.writeFileSync(statusFile, '');

  env = {
    ...baseEnv,
    PATH: `${binDir}:${process.env.PATH}`,
    STATUS_FILE: statusFile,
    STUB_LOG: logFile,
  };

  writeStub('gh', ghStub('echo "${2##*/}" >> "$STATUS_FILE"'));
  writeStub('npm', `
    [ "$1" = "version" ] || exit 2
    printf '{ "version": "%s" }\\n' "$2" > package.json`);
  writeStub('npx', `
    case "$1 $2 $3" in
      "changie next major") echo 4.0.0 ;;
      "changie next minor") echo 3.3.0 ;;
      "changie next "*) echo 3.2.4 ;;
      "changie batch "*) echo "## $3" > ".changes/$3.md"; rm .changes/unreleased/*.yaml ;;
      *) exit 2 ;;
    esac`);
  // Picks the first version offered.
  writeStub('node', `
    case "$1" in
      */selectVersion.js) echo "$3" ;;
      */dedupeUnreleasedDependencyFragments.js) ;;
      *) exec "$REAL_NODE" "$@" ;;
    esac`);

  fs.cpSync(path.join(templateDir, 'work'), workDir, { recursive: true });
  fs.cpSync(path.join(templateDir, 'remote.git'), remoteDir, { recursive: true });
});

afterEach(() => {
  fs.rmSync(tmpDir, { recursive: true, force: true });
});

const expectNothingReleased = (startSha) => {
  expect(remoteMaster()).toBe(startSha);
  expect(remoteRefs()).toEqual(['refs/heads/master']);
  expect(git(workDir, 'rev-parse', 'HEAD')).toBe(startSha);
  expect(git(workDir, 'tag')).toBe('');
  expect(git(workDir, 'status', '--porcelain')).toBe('');
  expect(fs.existsSync(path.join(workDir, '.changes/unreleased/fix.yaml'))).toBe(true);
};

describe('release.sh', () => {
  it('releases master and the tag, and removes the temporary branch', () => {
    const startSha = remoteMaster();
    const result = release();
    expect(result.output).toMatch(/successfully updated and pushed/);
    expect(result.status).toBe(0);

    const releaseSha = remoteMaster();
    expect(git(remoteDir, 'rev-parse', `${releaseSha}^`)).toBe(startSha);
    expect(git(remoteDir, 'log', '-1', '--format=%s', releaseSha)).toBe('chore(release): 3.2.4');
    expect(git(remoteDir, 'rev-parse', `${releaseTag}^{commit}`)).toBe(releaseSha);
    expect(git(remoteDir, 'cat-file', '-t', releaseTag)).toBe('tag');
    expect(git(remoteDir, 'show', `${releaseSha}:filter-force-refresh.php`)).toMatch(/Version: 3\.2\.4/);
    expect(remoteRefs()).toEqual(['refs/heads/master', `refs/tags/${releaseTag}`]);
    expect(git(workDir, 'rev-parse', 'HEAD', 'origin/master')).toBe(`${releaseSha}\n${releaseSha}`);
    expect(git(workDir, 'status', '--porcelain')).toBe('');
    expect(loggedCalls().pop()).toBe(
      `api repos/{owner}/{repo}/statuses/${releaseSha} -f state=success -f context=Beta Release -f description=Production release ${releaseTag}, not a beta.`,
    );
  });

  it.each(['major', 'minor'])('releases a minor version with a Feature (%s) fragment', (size) => {
    fs.writeFileSync(path.join(workDir, '.changes/unreleased/feature.yaml'), `kind: Feature (${size})\n`);
    git(workDir, 'add', '.');
    git(workDir, 'commit', '-q', '-m', 'feat: Add a feature');
    // Master takes this commit as if its pull request had a beta.
    fs.writeFileSync(statusFile, `${git(workDir, 'rev-parse', 'HEAD')}\n`);
    git(workDir, 'push', '-q', 'origin', 'master');
    writeStub('node', `
      case "$1" in
        */selectVersion.js) echo "$5" ;;
        */dedupeUnreleasedDependencyFragments.js) ;;
        *) exec "$REAL_NODE" "$@" ;;
      esac`);
    const result = release();
    expect(result.output).toMatch(/successfully updated and pushed/);
    expect(remoteRefs()).toEqual(['refs/heads/master', 'refs/tags/v3.3.0']);
  });

  it('undoes everything, including the tag, when master is refused', () => {
    const startSha = remoteMaster();
    // The status call works, but the ruleset never sees it.
    writeStub('gh', ghStub('exit 0'));
    const result = release();
    expect(result.status).toBe(1);
    expect(result.output).toMatch(/"Beta Release" is expected/);
    expect(result.output).toMatch(/Nothing was released/);
    expectNothingReleased(startSha);
  });

  it('undoes everything when the status is refused', () => {
    const startSha = remoteMaster();
    writeStub('gh', ghStub('exit 1'));
    const result = release();
    expect(result.status).toBe(1);
    expect(result.output).toMatch(/Unable to set the Beta Release status/);
    expectNothingReleased(startSha);
  });

  it('undoes everything when the temporary branch is refused', () => {
    const startSha = remoteMaster();
    writeExecutable(path.join(remoteDir, 'hooks', 'update'), 'exit 1');
    const result = release();
    expect(result.status).toBe(1);
    expect(result.output).toMatch(/Unable to push the release commit/);
    expect(result.output).not.toMatch(/Unable to delete the temporary branch/);
    expectNothingReleased(startSha);
  });

  it('never tags or pushes when the release commit fails', () => {
    const startSha = remoteMaster();
    writeExecutable(path.join(workDir, '.git', 'hooks', 'pre-commit'), 'exit 1');
    const result = release();
    expect(result.status).toBe(1);
    expect(result.output).toMatch(/Unable to prepare version 3\.2\.4/);
    expectNothingReleased(startSha);
  });

  it('undoes everything when the plugin version cannot be set', () => {
    const startSha = remoteMaster();
    writeStub('npm', `printf '{ "version": "" }\\n' > package.json`);
    const result = release();
    expect(result.status).toBe(1);
    expect(result.output).toMatch(/Unable to prepare version 3\.2\.4/);
    expectNothingReleased(startSha);
  });

  it('undoes everything when it is interrupted', () => {
    const startSha = remoteMaster();
    writeStub('gh', ghStub('kill -INT 0; exit 0'));
    const result = release();
    expect(result.status).toBe(130);
    expect(result.output).toMatch(/Nothing was released/);
    expectNothingReleased(startSha);
  });

  it('keeps the release when the push lands but reports an error', () => {
    writeStub('git', `
      "${findGit()}" "$@" || exit $?
      [ "$1 $2" != "push --atomic" ]`);
    const result = release();
    expect(result.output).toMatch(/successfully updated and pushed/);
    expect(result.status).toBe(0);
    expect(remoteRefs()).toEqual(['refs/heads/master', `refs/tags/${releaseTag}`]);
    expect(git(workDir, 'rev-parse', 'HEAD')).toBe(remoteMaster());
  });

  it('undoes nothing locally when GitHub cannot be reached after the push', () => {
    const offline = path.join(tmpDir, 'offline');
    writeStub('git', `
      [ "$1 $2" = "push --atomic" ] && touch "${offline}"
      case "$1" in push|ls-remote) [ -e "${offline}" ] && exit 128 ;; esac
      exec "${findGit()}" "$@"`);
    const startSha = remoteMaster();
    const result = release();
    fs.rmSync(offline);
    expect(result.status).toBe(1);
    expect(result.output).toMatch(/Unable to tell whether v3\.2\.4 was released/);
    expect(result.output).toContain(`git push origin --delete ${candidateBranch}`);
    expect(git(workDir, 'rev-parse', 'HEAD^')).toBe(startSha);
    expect(git(workDir, 'tag')).toBe(releaseTag);
  });

  it('undoes nothing locally when the push is interrupted before it lands', () => {
    const startSha = remoteMaster();
    writeStub('git', `
      [ "$1 $2" = "push --atomic" ] && { kill -INT 0; exit 130; }
      exec "${findGit()}" "$@"`);
    const result = release();
    expect(result.status).toBe(130);
    expect(result.output).toMatch(/Unable to tell whether v3\.2\.4 was released/);
    expect(git(workDir, 'rev-parse', 'HEAD^')).toBe(startSha);
    expect(git(workDir, 'tag')).toBe(releaseTag);
    expect(remoteRefs()).toEqual(['refs/heads/master']);
  });

  it('undoes the local release when another machine releases the version first', () => {
    const startSha = remoteMaster();
    writeStub('gh', ghStub(`git push -q origin ${startSha}:refs/tags/${releaseTag}`));
    const result = release();
    expect(result.status).toBe(1);
    expect(result.output).toMatch(/Nothing was released/);
    expect(git(workDir, 'rev-parse', 'HEAD')).toBe(startSha);
    expect(git(workDir, 'tag')).toBe('');
    expect(remoteMaster()).toBe(startSha);
  });

  it('replaces a temporary branch left behind by an earlier run', () => {
    git(workDir, 'commit', '-q', '--allow-empty', '-m', 'chore: Old candidate');
    git(workDir, 'push', '-q', 'origin', `HEAD:refs/heads/${candidateBranch}`);
    git(workDir, 'reset', '-q', '--hard', 'HEAD^');
    expect(release().status).toBe(0);
    expect(remoteRefs()).toEqual(['refs/heads/master', `refs/tags/${releaseTag}`]);
  });

  describe('refuses to start', () => {
    const expectRefusal = (message) => {
      const head = git(workDir, 'rev-parse', 'HEAD');
      const status = git(workDir, 'status', '--porcelain');
      const refs = remoteRefs();
      const result = release();
      expect(result.status).toBe(1);
      expect(result.output).toMatch(message);
      expect(git(workDir, 'rev-parse', 'HEAD')).toBe(head);
      expect(git(workDir, 'status', '--porcelain')).toBe(status);
      expect(remoteRefs()).toEqual(refs);
    };

    it('from another branch', () => {
      git(workDir, 'checkout', '-q', '-b', 'feature');
      expectRefusal(/Cannot release while on branch feature/);
    });

    it('without unreleased fragments', () => {
      git(workDir, 'rm', '-q', '.changes/unreleased/fix.yaml');
      expectRefusal(/No unreleased changie fragments/);
    });

    it('with uncommitted changes', () => {
      fs.appendFileSync(path.join(workDir, 'CHANGELOG.md'), 'Draft\n');
      expectRefusal(/Commit or discard your local changes/);
    });

    it('with a fragment that was never committed', () => {
      fs.writeFileSync(path.join(workDir, '.changes/unreleased/new.yaml'), 'kind: Bug fix\n');
      expectRefusal(/Commit or discard your local changes/);
    });

    it('with commits that are not on GitHub', () => {
      git(workDir, 'commit', '-q', '--allow-empty', '-m', 'fix: No beta');
      expectRefusal(/does not match master on GitHub/);
    });

    it('when a commit is made while the version menu is open', () => {
      writeStub('node', 'git commit -q --allow-empty -m "fix: No beta"; echo "$3"');
      const result = release();
      expect(result.status).toBe(1);
      expect(result.output).toMatch(/does not match master on GitHub/);
      expect(git(workDir, 'log', '-1', '--format=%s')).toBe('fix: No beta');
      expect(remoteRefs()).toEqual(['refs/heads/master']);
    });

    // The version menu offers patch, major and minor, in that order.
    it.each([
      ['major', '4.0.0', '$4'],
      ['minor', '3.3.0', '$5'],
    ])('a %s version without a Feature fragment', (_, version, choice) => {
      writeStub('node', `echo "${choice}"`);
      expectRefusal(new RegExp(`Version ${version.replaceAll('.', '\\.')} is a major or minor release and needs at least one Feature fragment`));
      expect(git(workDir, 'tag')).toBe('');
      expect(loggedCalls().filter((call) => call.includes('/statuses/'))).toEqual([]);
    });

    it('when gh cannot write to the repository', () => {
      writeStub('gh', 'exit 1');
      expectRefusal(/gh auth login/);
    });

    it('when the tag is already on GitHub', () => {
      git(workDir, 'push', '-q', 'origin', `HEAD:refs/tags/${releaseTag}`);
      expectRefusal(/Tag v3\.2\.4 already exists on GitHub/);
    });
  });
});
