#!/usr/bin/env bash
# Fails unless the bootstrap's Version header and Core::VERSION agree.
# With an argument (a release version such as 1.2.0), also fails unless both equal it.
set -eu

header=$(sed -n 's/^[ *]*Version:[[:space:]]*//p' wdg-support-monitor.php | tr -d '\r' | head -n 1)
core=$(sed -n "s/^[[:space:]]*const VERSION = '\([^']*\)';.*/\1/p" src/Core.php | tr -d '\r' | head -n 1)

if [ -z "$header" ] || [ -z "$core" ]; then
	echo "::error::Could not read a version (bootstrap header: '$header', Core::VERSION: '$core')"
	exit 1
fi

if [ "$header" != "$core" ]; then
	echo "::error::Bootstrap Version header '$header' does not match Core::VERSION '$core'"
	exit 1
fi

if [ $# -gt 0 ] && [ "$1" != "$core" ]; then
	echo "::error::Release version '$1' does not match the committed version '$core'. Bump both before releasing."
	exit 1
fi

echo "Version $core"
