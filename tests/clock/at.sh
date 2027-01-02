#!/bin/bash
# Tests at another hour and on another day. The clock of the computer stays as it is, see clock.php.
#   tests/clock/at.sh '2028-02-29 23:58 Asia/Kuala_Lumpur' php tests/run.php calm
# Any command can stand there, also php_part.sh. 'now' is the real time with the written functions: what is red there is not red by the hour.
GN_CLOCK="$(cd "$(dirname "$0")" && pwd)"; GN_AT="$1"; shift
export GN_CLOCK GN_AT PHP_INI_SCAN_DIR=":$GN_CLOCK"
unset GN_CLOCK_FROM
exec "$@"
