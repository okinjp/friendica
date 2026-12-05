#!/bin/sh
# Export each topic branch as a format-patch series.
#
# The series starts at the branch's fork point: the merge-base
# with the upstream branch it forked from, derived per branch the
# same way as in rebase_check.sh. UPSTREAM_REF, if set, overrides
# the derivation for all branches.
set -eu

FORK_URL="${FORK_URL:-https://github.com/okinjp/friendica.git}"
UPSTREAM_URL="${UPSTREAM_URL:-https://github.com/friendica/friendica.git}"
TOPIC_BRANCHES="${TOPIC_BRANCHES:-}"
if [ -z "$TOPIC_BRANCHES" ]; then
  echo "ERROR: TOPIC_BRANCHES is required (no default; pass it as a workflow input)." >&2
  exit 2
fi
OUT="${OUT:-${GITHUB_WORKSPACE:-.}/patches}"

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
mkdir -p "$OUT"

git clone --quiet --no-checkout "$FORK_URL" "$WORK/repo"
cd "$WORK/repo"
git remote add upstream "$UPSTREAM_URL"
git fetch --quiet upstream
git fetch --quiet origin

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

for branch in $TOPIC_BRANCHES; do
  if ! git rev-parse --verify --quiet "origin/$branch" >/dev/null; then
    echo "== $branch: not present on fork yet, skipping"
    continue
  fi
  if [ -n "${UPSTREAM_REF:-}" ]; then
    base_ref="upstream/$UPSTREAM_REF"
  else
    base_name="$(derive_base "$branch")"
    [ -n "$base_name" ] || { echo "== $branch: no upstream base could be derived, skipping"; continue; }
    base_ref="upstream/$base_name"
  fi
  fork_point="$(git merge-base "$base_ref" "origin/$branch")"
  dir="$OUT/$(echo "$branch" | tr '/' '-')"
  mkdir -p "$dir"
  git format-patch --quiet -o "$dir" "$fork_point..origin/$branch"
  echo "== $branch: exported $(ls "$dir" | wc -l) patch(es) to $dir (base $base_ref)"
done
