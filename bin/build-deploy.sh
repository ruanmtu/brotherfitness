#!/usr/bin/env bash
# Monta o pacote de envio para o Hostinger:
#   public_html/  -> páginas públicas (conteúdo de public/)
#   public_html/app/ -> src/ e config.php, bloqueados pelo navegador
# Credenciais NÃO entram no pacote: o servidor usa app/config.local.php, criado no gerenciador de arquivos.
set -euo pipefail
cd "$(dirname "$0")/.."
OUT=deploy/public_html
rm -rf deploy && mkdir -p "$OUT/app/src"

cp -r public/. "$OUT/"
cp src/*.php "$OUT/app/src/"
cp config.php "$OUT/app/config.php"
# Programa da recepção (PC local): worker, scripts do Windows e estrutura do banco
cp bin/worker.php "$OUT/app/worker.php"
cp -r local "$OUT/app/local"
cp sql/schema.sql "$OUT/app/schema.sql"
echo "$(date -u +%Y%m%d%H%M)-$(git rev-parse --short HEAD 2>/dev/null || echo local)" > "$OUT/app/VERSION"

# Caminhos: páginas da raiz usam app/, páginas em pastas usam ../app/
find "$OUT" -maxdepth 1 -name '*.php' -exec sed -i "s|/../src/|/app/src/|g; s|/../config.php|/app/config.php|g" {} +
find "$OUT/admin" "$OUT/aluno" "$OUT/api" -name '*.php' -exec sed -i "s|/../../src/|/../app/src/|g" {} +
sed -i "s|/../src/|/src/|g" "$OUT/app/worker.php"
sed -i "s|/../public/assets/img/|/../../assets/img/|g; s|/../public' . \$path|/../..' . \$path|g" "$OUT/app/src/layout.php"

cat > "$OUT/.htaccess" <<'HT'
Options -Indexes
DirectoryIndex index.php
# Repassa a chave da catraca (Authorization) para o PHP
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1
HT
cat > "$OUT/app/.htaccess" <<'HT'
Require all denied
HT

(cd deploy/public_html && zip -qr ../../brotherfitness-public_html.zip .)
echo "Pacote pronto: brotherfitness-public_html.zip"
