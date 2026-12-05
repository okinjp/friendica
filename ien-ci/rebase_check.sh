#!/bin/sh
# Trial-rebase each topic branch onto its upstream base.
#
# The base is derived per branch from the branch's own history:
# among the upstream branches, the one whose merge-base with the
# topic branch is newest is the branch it forked from. Rebasing is
# tried onto that branch's current head. UPSTREAM_REF, if set,
# overrides the derivation for all branches. If no upstream branch
# shares history with a topic branch, that branch fails the check
# (nothing is pushed for it).
#
# - Clean rebase: pushed only when PUSH_REBASE=1 (topic branches
#   only, --force-with-lease). Push uses the HTTPS token in
#   PUSH_TOKEN when set, else the deploy key in GH_DEPLOY_KEY
#   (a CI file variable).
# - Conflict: reported with the conflicted file list; never
#   auto-resolved.
set -eu

FORK_URL="${FORK_URL:-https://github.com/okinjp/friendica.git}"
FORK_SSH_URL="${FORK_SSH_URL:-git@github.com:okinjp/friendica.git}"
UPSTREAM_URL="${UPSTREAM_URL:-https://github.com/friendica/friendica.git}"
# Topic branches to keep rebased onto their upstream base. Empty for now:
# ien/emoji-reactions was deleted on 2026-12-03 after full integration into
# ien/stable, and ien/moderation does not exist yet. Add a branch here (or
# set the TOPIC_BRANCHES CI variable) when a new topic branch is created.
TOPIC_BRANCHES="${TOPIC_BRANCHES:-}"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

if [ "${PUSH_REBASE:-0}" = "1" ]; then
  if [ -n "${PUSH_TOKEN:-}" ]; then
    PUSH_URL="https://x-access-token:${PUSH_TOKEN}@github.com/okinjp/friendica.git"
  elif [ -n "${GH_DEPLOY_KEY:-}" ] && [ -f "${GH_DEPLOY_KEY}" ]; then
    mkdir -p ~/.ssh
    cp "${GH_DEPLOY_KEY}" ~/.ssh/deploy_key
    chmod 600 ~/.ssh/deploy_key
    ssh-keyscan -t ed25519,rsa github.com >> ~/.ssh/known_hosts 2>/dev/null
    export GIT_SSH_COMMAND="ssh -i ~/.ssh/deploy_key -o IdentitiesOnly=yes -o UserKnownHostsFile=$HOME/.ssh/known_hosts"
    PUSH_URL="$FORK_SSH_URL"
  else
    echo "ERROR: PUSH_REBASE=1 requires PUSH_TOKEN or GH_DEPLOY_KEY (file variable)." >&2
    exit 2
  fi
fi

git clone --quiet --no-checkout "$FORK_URL" "$WORK/repo"
cd "$WORK/repo"
# A fresh CI container has no git identity; without one, rebase
# refuses to create commits and every branch looks like a conflict.
git config user.name "friendica-patch-ci"
git config user.email "patch-ci@ien.okin-jp.net"
git remote add upstream "$UPSTREAM_URL"
git fetch --quiet upstream
git fetch --quiet origin

# Print the upstream branch (without the upstream/ prefix) whose
# merge-base with $1 is newest. Empty when no history is shared.
derive_base() {
  best=""; best_time=-1
  for ref in $(git for-each-ref --format='%(refname:short)' refs/remotes/upstream); do
    case "$ref" in upstream/HEAD) continue;; esac
    mb="$(git merge-base "origin/$1" "$ref" 2>/dev/null || true)"
    [ -n "$mb" ] || continue
    t="$(git show -s --format=%ct "$mb")"
    if [ "$t" -gt "$best_time" ]; then best_time="$t"; best="${ref#upstream/}"; fi
  done
  printf '%s' "$best"
}

STATUS=0
for branch in $TOPIC_BRANCHES; do
  if ! git rev-parse --verify --quiet "origin/$branch" >/dev/null; then
    echo "== $branch: not present on fork yet, skipping"
    continue
  fi
  if [ -n "${UPSTREAM_REF:-}" ]; then
    base="$UPSTREAM_REF"
  else
    base="$(derive_base "$branch")"
  fi
  if [ -z "$base" ] || ! git rev-parse --verify --quiet "upstream/$base" >/dev/null; then
    echo "== $branch: no upstream base could be derived, failing this branch"
    STATUS=1
    continue
  fi
  echo "== $branch: base is upstream/$base"
  git checkout --quiet -B "trial/$branch" "origin/$branch"
  if git rebase --quiet "upstream/$base" 2>"$WORK/rebase.err"; then
    echo "== $branch: rebase onto upstream/$base is CLEAN"
    if [ "${PUSH_REBASE:-0}" = "1" ]; then
      # Give the lease the value we fetched at job start, explicitly:
      # pushing to a bare URL leaves git without a remote-tracking
      # ref to lease against, and the push is rejected as stale.
      # A failed push is reported, never fatal to the other branches.
      if git push --quiet --force-with-lease="refs/heads/$branch:$(git rev-parse "origin/$branch")" "$PUSH_URL" "HEAD:refs/heads/$branch" 2>"$WORK/push.err"; then
        echo "== $branch: pushed (GitHub CI will verify)"
      else
        echo "== $branch: PUSH FAILED"
        sed 's/^/   /' "$WORK/push.err" | head -5
        STATUS=1
      fi
    fi
  else
    if [ -n "$(git diff --name-only --diff-filter=U)" ]; then
      echo "== $branch: CONFLICT rebasing onto upstream/$base"
      git diff --name-only --diff-filter=U | sed 's/^/   conflict: /'
    else
      # No unmerged files: the rebase failed for another reason.
      # Show git's own message instead of calling it a conflict.
      echo "== $branch: ERROR rebasing onto upstream/$base (not a conflict)"
      sed 's/^/   /' "$WORK/rebase.err" | head -5
    fi
    git rebase --abort 2>/dev/null || true
    STATUS=1
  fi
done
exit "$STATUS"
