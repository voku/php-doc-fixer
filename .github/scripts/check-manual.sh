#!/usr/bin/env bash
#
# Checks the whole manual, and creates one patch for each topic that can be fixed.
#
# Writes "report.md", "summary.md" and "patches/<topic>.diff". The two repositories are not changed.
# It only fails if something could not be checked, findings are no error.

set -euo pipefail
export LC_ALL=C

if (( $# < 3 )); then
    echo "Usage: $0 <doc-en> <php-src> <output directory> [<report.md of an earlier check>]" >&2
    exit 2
fi

# the old patches are deleted, so it must not be a directory with something else
if [[ -d $3 && -n $(ls -A "$3") && ! -s $3/summary.md ]]; then
    echo "The directory \"$3\" is not empty, and not from an earlier check." >&2
    exit 2
fi

fixer=$(realpath "$(dirname "$0")/../../bin/phpdocfixer")
manual=$(realpath "$1")
php_src=$(realpath "$2")
mkdir -p "$3/patches"
output=$(realpath "$3")
previous=${4:-}
work=$(mktemp -d)
export fixer manual php_src output work

# git can not handle this in parallel
worktree() {
    flock "$work/lock" git -C "$manual" worktree "$@"
}

# a copy without the local changes, so that only the changes of the fixer are in the patch
copy_manual() {
    worktree add --quiet --detach "$work/$1" HEAD
}

# The exit code is also 1 if there is something to fix, or if a page could not be checked. But the report is the last
# thing that is written, so without it the run was not complete, and the patch would not be either.
run_fixer() {
    local copy=$1
    shift
    if ! php "$fixer" manual --php-src="$php_src" --report="$work/$copy.md" "$@" "$work/$copy" > "$work/$copy.log" 2>&1 \
        && [[ ! -s $work/$copy.md ]]; then
        cat "$work/$copy.log" >&2
        return 1
    fi
}

create_patch() {
    copy_manual "$1"
    run_fixer "$1" --fix --only="$1"
    git -C "$work/$1" add --intent-to-add --all
    git -C "$work/$1" diff > "$output/patches/$1.diff"
    worktree remove --force "$work/$1"
}
export -f worktree copy_manual run_fixer create_patch

clean_up() {
    for copy in "$work"/*/; do
        [[ -e $copy.git ]] && worktree remove --force "$copy"
    done
    rm -rf "$work"
}
trap clean_up EXIT

# the number of the line is left out, because it also changes if something else is added to the page
list_findings() {
    awk '/^### / { topic = $2 } /^- `/ { sub(/:[0-9]+`/, "`"); print "- **" topic "** " substr($0, 3) }' "$1" | sort -u
}

print_section() {
    if [[ -s $2 ]]; then
        printf '\n## %s (%d)\n\n' "$1" "$(wc -l < "$2")"
        cat "$2"
    fi
}

rm -f "$output/report.md" "$output/summary.md" "$output"/patches/*.diff
copy_manual manual
run_fixer manual
mv "$work/manual.md" "$output/report.md"
awk '/^## / { fixable = $2 == "Fixable" } fixable && /^### / { print $2 }' "$output/report.md" \
    | xargs -r -P "$(nproc)" -I '{}' bash -c 'set -euo pipefail; create_patch "$1"' _ '{}'

list_findings "$output/report.md" > "$work/now"
{
    echo '# PHP manual'
    echo
    echo "\`php/doc-en\` $(git -C "$manual" log -1 --format='%h (%cs)'). $(grep '^Compared with' "$output/report.md")"
    if [[ -n $previous && -s $previous ]]; then
        list_findings "$previous" > "$work/before"
        comm -13 "$work/before" "$work/now" > "$work/new"
        comm -23 "$work/before" "$work/now" > "$work/gone"
        [[ -s $work/new || -s $work/gone ]] || printf '\nNothing changed since the last check.\n'
        print_section 'New since the last check' "$work/new"
        print_section 'Not reported any more' "$work/gone"
    else
        printf '\nNo earlier report is available, so nothing is marked as new.\n'
    fi

    printf '\n## Patches\n\nOne topic is one pull request for `php/doc-en`, and a person has to review it first.\n\n| Patch | Pages |\n| --- | --- |\n'
    for patch in "$output"/patches/*.diff; do
        [[ -e $patch ]] && echo "| \`$(basename "$patch")\` | $(grep -c '^diff --git' "$patch") |"
    done
    printf '\n<details>\n<summary>The whole report</summary>\n\n'
    sed 's/^#/##/' "$output/report.md"
    printf '\n</details>\n'
} > "$output/summary.md"

if grep -q '^## Not checked' "$output/report.md"; then
    echo 'Some files could not be checked, see "Not checked" in the report.' >&2
    exit 1
fi
