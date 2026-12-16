#!/bin/sh
# Builds a fully static foehn-bergamot binary. Run it in an Alpine container, on the machine
# architecture (x86_64 or aarch64): the binary is built for the architecture it runs on.
#
#   docker run --rm -v "$PWD:/src" -v "$PWD/dist:/out" alpine:3.21 \
#     sh /src/packages/bergamot/engine/build.sh /out
#
# Writes /out/foehn-bergamot-linux-x86_64 or /out/foehn-bergamot-linux-arm64.
set -eu

here=$(cd "$(dirname "$0")" && pwd)
out=${1:-/out}
work=${WORK_DIRECTORY:-/build}

# shellcheck source=ENGINE_REF
. "$here/ENGINE_REF"

apk add --no-cache build-base cmake git pcre2-dev linux-headers bash >/dev/null

case "$(uname -m)" in
  x86_64)
    platform=linux-x86_64
    set -- -DUSE_WASM_COMPATIBLE_SOURCE=ON -DBUILD_ARCH=x86-64-v2
    ;;
  aarch64)
    platform=linux-arm64
    set -- -DUSE_WASM_COMPATIBLE_SOURCE=OFF -DUSE_ONNX_SGEMM=OFF -DBUILD_ARCH=armv8-a \
      "-DCMAKE_CXX_FLAGS=-DARM -DFMA -DSSE -include fenv.h -flax-vector-conversions -fno-strict-aliasing"
    ;;
  *)
    echo "No build for $(uname -m)." >&2
    exit 1
    ;;
esac

# The exact commit of the engine, with the submodules of inference/ (not emsdk: only the WASM build uses it).
mkdir -p "$work" "$out"
cd "$work"
git init -q source
cd source
git remote add origin "$ENGINE_REPOSITORY"
git fetch -q --depth 1 origin "$ENGINE_COMMIT"
git checkout -q FETCH_HEAD

# Marian reads .git/logs/HEAD to write its revision.
mkdir -p .git/logs
touch .git/logs/HEAD

paths=$(git config -f .gitmodules --get-regexp '^submodule\..*\.path$' | awk '{ print $2 }' | grep '^inference/' | grep -v emsdk)
# shellcheck disable=SC2086
git submodule update -q --init --recursive -- $paths

# GCC 14 headers no longer include <cstdint> through <algorithm>, and this faiss header
# needs int64_t. Only the arm64 build compiles faiss.
sed -i 's|^#pragma once$|#pragma once\n#include <cstdint>|' inference/marian-fork/src/3rd_party/faiss/utils/misc.h

# musl has only the XSI strerror_r(), which returns an int, but g++ defines _GNU_SOURCE,
# and musl does not define _POSIX_C_SOURCE, so zstr picks the GNU one. Pick the XSI one
# whenever the C library is not glibc.
sed -i 's@^#elif (_POSIX_C_SOURCE@#elif !defined(__GLIBC__) || (_POSIX_C_SOURCE@' inference/marian-fork/src/3rd_party/zstr/strict_fstream.hpp

# musl has no execinfo.h. Marian only uses it to print a call stack when it fails, so an
# empty one is enough.
if [ ! -f /usr/include/execinfo.h ]; then
  mkdir -p /usr/local/include
  cat > /usr/local/include/execinfo.h <<'H'
#pragma once
static inline int backtrace(void **buffer, int size) { (void) buffer; (void) size; return 0; }
static inline char **backtrace_symbols(void *const *buffer, int size) { (void) buffer; (void) size; return 0; }
static inline void backtrace_symbols_fd(void *const *buffer, int size, int fd) { (void) buffer; (void) size; (void) fd; }
H
fi

# Our command-line program, next to the other applications of the engine.
cp "$here/foehn_cli.cpp" inference/src/app/foehn_cli.cpp
cat >> inference/src/app/CMakeLists.txt <<'CMAKE'

add_executable(foehn-bergamot foehn_cli.cpp)
target_link_libraries(foehn-bergamot PRIVATE bergamot-translator-source)
CMAKE

mkdir -p inference/build
cd inference/build
cmake .. \
  -DCMAKE_BUILD_TYPE=Release -DCOMPILE_CUDA=off -DUSE_MKL=off -DUSE_STATIC_LIBS=ON -DUSE_DOXYGEN=off \
  -DGIT_SUBMODULE=OFF -DCMAKE_POLICY_VERSION_MINIMUM=3.5 \
  -DCMAKE_EXE_LINKER_FLAGS="-static -pthread" \
  "$@" >"$work/cmake.log" 2>&1 || { tail -40 "$work/cmake.log"; exit 1; }
make -k -j"$(nproc)" foehn-bergamot >"$work/make.log" 2>&1 || { grep -E 'error' -B2 -A3 "$work/make.log" | head -60; exit 1; }

binary="$out/foehn-bergamot-$platform"
cp src/app/foehn-bergamot "$binary"
strip "$binary"

# A static binary has no dynamic loader.
if readelf -l "$binary" | grep -q INTERP; then
  echo "$binary is not static." >&2
  exit 1
fi

ls -l "$binary"
sha256sum "$binary"
