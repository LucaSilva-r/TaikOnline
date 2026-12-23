#!/usr/bin/env bash
# Generate TaikOnline's own self-signed CA + leaf certificates for the host names a
# cabinet connects to, so legacy-tls-proxy can answer for them now that the official
# service is gone. Every key is made here: none of the original certificates or keys
# is used or included.
#
#   donderhiroba  donderhiroba.jp
#   mucha         *.mucha-prd.nbgi-amnet.jp
#   vsapi         vsapi.taiko-p.jp
#   donder        vsapi.donderhiroba.jp (optional)

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT_DIR="${REPO_ROOT}/certificates/generated"
DAYS=7000

usage() {
    cat <<USAGE
Usage: $0 [--out-dir DIR] [--days N]

Generates open-source CA + leaf cert pairs into:
  ${OUT_DIR}/donderhiroba/  ca.{pem,key}  leaf.{pem,key}
  ${OUT_DIR}/mucha/         ca.{pem,key}  leaf.{pem,key}
  ${OUT_DIR}/vsapi/         ca.{pem,key}  leaf.{pem,key}
  ${OUT_DIR}/donder/        ca.{pem,key}  leaf.{pem,key}

Defaults: out-dir=${OUT_DIR} days=${DAYS}

Idempotent: skips regeneration if all expected files already exist.
USAGE
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --out-dir) OUT_DIR="$2"; shift 2 ;;
        --days)    DAYS="$2"; shift 2 ;;
        -h|--help) usage; exit 0 ;;
        *) echo "unknown arg: $1" >&2; usage; exit 1 ;;
    esac
done

# Generate one CA + one leaf signed by it.
#
# Args:
#   $1  slot-name (used for output subdir)
#   $2  CA subject (one-line OpenSSL "/" form)
#   $3  leaf subject
#   $4  leaf SAN list (DNS:..,DNS:..)
generate_pair() {
    local name="$1"
    local ca_subj="$2"
    local leaf_subj="$3"
    local leaf_san="$4"
    local dir="${OUT_DIR}/${name}"

    if [[ -f "${dir}/ca.pem" && -f "${dir}/ca.key" \
        && -f "${dir}/leaf.pem" && -f "${dir}/leaf.key" ]]; then
        echo "[skip] ${name}: all files already exist in ${dir}"
        return
    fi

    mkdir -p "${dir}"

    # CA
    openssl genrsa -out "${dir}/ca.key" 2048 2>/dev/null
    openssl req -new -x509 -key "${dir}/ca.key" \
        -days "${DAYS}" -sha256 \
        -subj "${ca_subj}" \
        -out "${dir}/ca.pem"

    # Leaf
    openssl genrsa -out "${dir}/leaf.key" 2048 2>/dev/null

    local cnf="${dir}/leaf.cnf"
    cat > "${cnf}" <<EOF
[req]
distinguished_name = dn
prompt = no
[dn]
EOF
    # convert "/X=Y/A=B" subject into key=value lines for OpenSSL config
    awk -v subj="${leaf_subj}" 'BEGIN {
        n = split(substr(subj, 2), parts, "/");
        for (i = 1; i <= n; i++) print parts[i];
    }' >> "${cnf}"
    cat >> "${cnf}" <<EOF
[v3_req]
subjectAltName = ${leaf_san}
EOF

    openssl req -new -key "${dir}/leaf.key" \
        -config "${cnf}" \
        -out "${dir}/leaf.csr"
    openssl x509 -req -in "${dir}/leaf.csr" \
        -CA "${dir}/ca.pem" -CAkey "${dir}/ca.key" -CAcreateserial \
        -days "${DAYS}" -sha256 \
        -extfile "${cnf}" -extensions v3_req \
        -out "${dir}/leaf.pem"

    rm -f "${dir}/leaf.csr" "${cnf}" "${dir}/ca.srl"

    # Chain file the TLS proxy will load: leaf followed by issuing CA.
    cat "${dir}/leaf.pem" "${dir}/ca.pem" > "${dir}/chain.pem"

    local ca_size leaf_size
    ca_size=$(wc -c < "${dir}/ca.pem")
    leaf_size=$(wc -c < "${dir}/leaf.pem")
    echo "[ok]   ${name}: ca=${ca_size}b leaf=${leaf_size}b -> ${dir}"
}

# donderhiroba.jp
generate_pair "donderhiroba" \
    "/C=JP/ST=Tokyo/L=Shinagawa/O=TaikOnline/CN=donderhiroba.jp" \
    "/C=JP/ST=Tokyo/O=TaikOnline/CN=donderhiroba.jp" \
    "DNS:donderhiroba.jp,DNS:*.donderhiroba.jp"

# Mucha: the wildcard covers every host name the cabinet asks for.
generate_pair "mucha" \
    "/C=JP/ST=Tokyo/L=Shinagawa-ku/O=TaikOnline/CN=dhcp01.prv.mucha-prd.nbgi-amnet.jp" \
    "/C=JP/CN=*.mucha-prd.nbgi-amnet.jp" \
    "DNS:*.mucha-prd.nbgi-amnet.jp"

# vsapi.taiko-p.jp: a separate leaf signed by the CA, as for the others.
generate_pair "vsapi" \
    "/C=JP/ST=Kanagawa/L=Kawasaki/O=TaikOnline/CN=vsapi.taiko-p.jp" \
    "/C=JP/ST=Kanagawa/O=TaikOnline/CN=vsapi.taiko-p.jp" \
    "DNS:vsapi.taiko-p.jp"

# vsapi.donderhiroba.jp: optional, only for the donderhiroba network path.
generate_pair "donder" \
    "/C=JP/ST=Tokyo/L=Shinagawa/O=TaikOnline/CN=vsapi.donderhiroba.jp" \
    "/C=JP/ST=Tokyo/O=TaikOnline/CN=vsapi.donderhiroba.jp" \
    "DNS:vsapi.donderhiroba.jp,DNS:donderhiroba.jp"

echo
echo "Done. Next steps:"
echo "  1. Restart legacy-tls-proxy (compose) so it loads the new chain files."
echo "  2. Add a DNS override so v402-front.mucha-prd.nbgi-amnet.jp resolves"
echo "     to the host running the proxy."
