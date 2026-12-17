#!/usr/bin/env bash
set -euo pipefail
base=$1
owner=$2
job=$3
[[ "$job" =~ ^olama-login-[0-9]+-[0-9]+$ ]]
[[ "$base" == /*/wp-content/plugins && -d "$base" && -f "$base/../../wp-settings.php" ]] ||
  { echo 'Check WP_PLUGINS_DIR and the WordPress installation.' >&2; exit 1; }
cd "$HOME/.olama-releases/$job"
target="$base/olama-login"
if [[ -L "$target" || ( -e "$target" && ! -f "$target/olama-login.php" ) ]]; then
  echo 'Refusing to replace an unexpected folder or symbolic link.' >&2
  exit 1
fi
[[ "$(stat -c %d .)" == "$(stat -c %d "$base")" ]] ||
  { echo 'Release and plugin folders must share a filesystem.' >&2; exit 1; }
sha256sum -c olama-login.zip.sha256
unzip -q olama-login.zip
for file in olama-login.php includes/Access.php includes/Telemetry.php assets/login.css; do
  test -s "olama-login/$file"
done
if [[ -n "$(find olama-login -type l -print -quit)" ]]; then
  echo 'Unexpected symlink in release.' >&2
  exit 1
fi
find olama-login -type d -exec chmod 755 {} +
find olama-login -type f -exec chmod 644 {} +
chown -R "$owner" olama-login
restore_previous() {
  if [[ -d previous && ! -e "$target" && ! -L "$target" ]]; then
    mv -T previous "$target"
  fi
}
trap restore_previous EXIT
trap 'exit 1' HUP INT TERM
if [[ -d "$target" ]]; then
  mv -T "$target" previous
fi
mv -T olama-login "$target"
trap - EXIT HUP INT TERM
echo "Olama Login installed. Release directory: $job"
