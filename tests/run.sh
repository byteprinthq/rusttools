#!/usr/bin/env bash
# run.sh <panel> (byteprint-live1, byteprint-all ...): every test of Tools for Rust on a test panel, one line for each part.
#   ends with 0: everything right   1: something wrong or without a result   3: nothing wrong, but a part was not tried (its line says why)
# It makes what the tests need and takes away only that. ONLY="units plans" tries only these. Never point it at a panel people use.
set -u; cd "$(dirname "$0")/.." || exit 1; export MSYS_NO_PATHCONV=1 MSYS2_ARG_CONV_EXCL='*' PYTHONDONTWRITEBYTECODE=1
id=rusttools; panel=${1:?which panel}; box=$panel-panel-1; d=/tmp/$id-run; wrong=0; skipped=0; made=
docker exec "$box" test -d "/app/extensions/$id" || { echo "nothing was tried: $box does not answer, or $id is not installed there"; exit 1; }
docker exec "$box" mkdir "$d" 2>/dev/null || { echo "nothing was tried: $box has $d already, another run is on or was killed"; exit 1; }
export TMPDIR="${TMPDIR:-${TEMP:-/tmp}}"
out=$(mktemp) && here=$(mktemp -d) || { docker exec "$box" rm -rf "$d"; echo "nothing was tried: no place for temporary files, set TMPDIR"; exit 1; }
away() {
    trap - EXIT INT TERM HUP
    [ -n "$made" ] && docker exec "$box" timeout 600 php "$d/tests/run.setup.php" clean >/dev/null 2>&1
    docker exec "$box" rm -rf "$d"; rm -rf "$out" "$here"
}
trap away EXIT; trap 'echo "stopped from outside, not finished"; exit 143' INT TERM HUP
tar -cf - $(ls -d extension.json plans.json games php database routes resources/lang resources/helper tests 2>/dev/null) | docker exec -i "$box" tar -C "$d" -xf - || { echo 'nothing was tried: the files did not arrive'; exit 1; }
[ -n "$(docker exec "$box" sh -c "diff -rq $d/php /app/extensions/$id/php 2>&1")" ] && { echo "WRONG the $id installed there is not this one"; wrong=1; }
since=$(docker exec "$box" date '+%F %T')

wanted() { [ -z "${ONLY:-}" ] || case " $ONLY " in *" $1 "*) true ;; *) false ;; esac; }
skip() { wanted "$1" || return 0; echo "$1: skipped, $2"; skipped=1; }
# told <name> <code>: one line from what is in $out.
told() {
    local said; said=$(grep -v '^[[:space:]]*$' "$out" | tail -1 | cut -c1-200)
    # The handler of the panel ends with 0 after an exception: a part is right only when its last line counts what was right.
    local right='^(([a-z]+: )?all right|[0-9]+ asked, 0 wrong(, peak [0-9]+ MB)?|(All )?[0-9]+ (right|fine)\.?|JSON right\.)$'
    if [ "$2" = 0 ] && grep -qE "$right" <<< "$said"; then echo "$1: $said"; return; fi
    echo "$1: WRONG (code $2$([ "$2" = 124 ] && echo ', took too long')) ${said:-no result}"; wrong=1
    grep -E 'WRONG|rror|xception' "$out" | head -15 | cut -c1-400 | sed 's/^/    /'
}
# part <name> <seconds> <file of tests/ and arguments>: in the container, where the limit counts too.
part() {
    local name=$1 most=$2 code=0; shift 2; wanted "$name" || return 0
    docker exec -w "$d" "$box" sh -c "timeout $most php tests/$*" > "$out" 2>&1 || code=$?
    told "$name" $code
}
# setup: the servers of this run. Without them the parts that need them are wrong, not quietly left out.
setup() {
    made=1
    docker exec "$box" timeout 600 php "$d/tests/run.setup.php" > "$out" 2>&1 && return 0
    echo "setup: WRONG, $(tail -3 "$out" | cut -c1-300)"; wrong=1; return 1
}

if wanted words; then code=0; node --experimental-strip-types tests/words.mjs > "$out" 2>&1 || code=$?; told words $code; fi
if wanted here; then code=0; node --experimental-strip-types tests/here.mjs > "$out" 2>&1 || code=$?; told here $code; fi
if wanted json; then code=0; node --experimental-strip-types tests/json.mjs > "$out" 2>&1 || code=$?; told json $code; fi
part units 300 units.php
part names 120 names.php
part zone 60 zone.php
part schedule 120 schedule.php
part plans 300 plans.php
if wanted panel || wanted end || wanted desk || wanted rights || wanted turn || wanted helper || wanted hard || wanted cut || wanted slow; then
    docker image inspect byteprint-rust-test:1 >/dev/null 2>&1 || docker build -q -t byteprint-rust-test:1 tests >/dev/null || { echo 'WRONG the image of the pretended server was not built'; wrong=1; }
    part panel 1100 panel.php
    part end 600 end.php
    part desk 600 desk.php
    part rights 900 rights.php
    part turn 300 turn.php
    part helper 400 helper.php
    part hard 1100 hard.php
    case " ${ONLY:-} " in *' cut '*) part cut 3600 cut.php ;; *) skip cut 'it takes 45 minutes with the real clocks: ONLY=cut' ;; esac
    case " ${ONLY:-} " in *' slow '*) part slow 1500 slow.php ;; *) skip slow 'it takes 21 minutes with the real clock: ONLY=slow' ;; esac
fi

# A refusal or a service being down is never written down as this extension having failed (RULES-FOR-AGENTS).
said=$(docker exec "$box" sh -c 'cat /app/storage/logs/laravel-$(date +%F).log 2>/dev/null' | grep -a 'Failed to load' | grep -aE "Failed to load .?\"$id\\\\?\"" | awk -v since="[$since" 'substr($0, 1, 20) >= since' | cut -c1-300)
if [ -z "$said" ]; then echo 'log: the panel wrote down no failure'; else echo "log: WRONG, $(wc -l <<< "$said") failures"; head -5 <<< "$said" | sed 's/^/    /'; wrong=1; fi
# A fault in our own code (a class that is not there, a wrong type) is wrong even where trying again hid it from every part above.
said=$(docker exec "$box" sh -c 'cat /app/storage/logs/laravel-$(date +%F).log 2>/dev/null' | grep -aE "\(\\\\?[A-Za-z]*Error\(code: .* at /app/extensions/$id/" | awk -v since="[$since" 'substr($0, 1, 20) >= since' | cut -c1-300)
if [ -z "$said" ]; then echo 'faults: none of ours in the log'; else echo "faults: WRONG, $(wc -l <<< "$said") of ours in the log"; head -5 <<< "$said" | sed 's/^/    /'; wrong=1; fi
[ $wrong = 1 ] && exit 1; [ $skipped = 1 ] && exit 3; exit 0
