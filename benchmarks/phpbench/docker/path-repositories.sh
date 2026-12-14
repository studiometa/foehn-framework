#!/bin/sh
# Point the project in the current folder at the Føhn packages of this
# repository, with copies (not symlinks), as an install from Packagist gives.
#
#   path-repositories foehn:foehn foehn-acf:acf ...   (package name:folder)
#
# The version is the one of the project's package.json, as in the HTTP benchmark.
set -eu

version="$(sed -n 's/.*"version": "\(.*\)".*/\1/p' package.json)"

for package in "$@"; do
    name="${package%%:*}"
    directory="${package##*:}"
    composer config "repositories.$name" \
        "{\"type\":\"path\",\"url\":\"../$directory\",\"options\":{\"symlink\":false,\"versions\":{\"studiometa/$name\":\"$version\"}}}"
done
