#!/bin/sh
# Runs the challenge examples on the production image and compares the exact
# output. It catches packaging faults (missing files, class map, permissions);
# the behaviour itself is proven by the test suites.
# VENDING_STORAGE (database by default, or json) reaches every container.
set -eu

image="${1:?usage: check-prod-image.sh <image>}"
volume="vending-prod-check-$$"
trap 'docker volume rm "$volume" > /dev/null 2>&1 || true' EXIT

failures=0

# expect <label> <expected stdout> <command…>: exit 0, exact stdout, empty stderr.
expect() {
    label="$1"
    expected="$2"
    shift 2
    errors="$(mktemp)"
    if actual="$("$@" 2> "$errors")"; then
        status=0
    else
        status=$?
    fi
    if [ "$status" -ne 0 ] || [ "$actual" != "$expected" ] || [ -s "$errors" ]; then
        echo "FAIL  $label: exit $status, output \"$actual\", expected \"$expected\"" >&2
        cat "$errors" >&2
        failures=$((failures + 1))
    else
        echo "ok    $label  $actual"
    fi
    rm -f "$errors"
}

check() {
    expect "run \"$1\"" "$2" docker run --rm -e VENDING_STORAGE -v "$volume:/app/var/state" "$image" run "$1"
}

# The three examples of the challenge, as an argument.
check "1, 0.25, 0.25, GET-SODA" "-> SODA"
check "0.10, 0.10, RETURN-COIN" "-> 0.10, 0.10"
check "1, GET-WATER" "-> WATER, 0.25, 0.10"

# The other documented ways in: standard input, another machine, the status.
expect "run from standard input" "-> JUICE" \
    sh -c "printf '1\\nGET-JUICE\\n' | docker run --rm -e VENDING_STORAGE -i -v '$volume:/app/var/state' '$image' run"
expect "run on the euro machine" "-> WATER, 0.05" \
    docker run --rm -e VENDING_STORAGE -v "$volume:/app/var/state" "$image" --machine=euro run "0.50, 0.20, GET-WATER"
expect "status" "Machine default" \
    sh -c "out=\$(docker run --rm -e VENDING_STORAGE -v '$volume:/app/var/state' '$image' status) && printf '%s\\n' \"\$out\" | head -n 1"

[ "$failures" -eq 0 ]
