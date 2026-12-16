#!/bin/bash
BASE=http://localhost:8000/api/v1
ID=4
REF=CMD-10062F810B
OUT=${1:-/tmp/v1_ref}
mkdir -p "$OUT"
c() { curl -s -w "\n[HTTP %{http_code}]\n" "$@"; }

c $BASE/commandes                       > $OUT/01_liste.txt
c $BASE/commandes/$ID                   > $OUT/02_une_par_id.txt
c $BASE/commandes/$REF                  > $OUT/03_une_par_ref.txt
c $BASE/commandes/CMD-INEXISTANTE       > $OUT/04_404.txt
c $BASE/inconnu                         > $OUT/05_route_404.txt
c -X POST $BASE/commandes -H "Content-Type: application/json" -d '{"client_id":"x"}' > $OUT/06_creation_invalide.txt
c -X POST $BASE/commandes -H "Content-Type: application/json" -d 'pas du json'        > $OUT/07_json_invalide.txt
c -X POST $BASE/commandes -H "Content-Type: application/json" \
  -d '{"client_id":999999,"mode_paiement":"cash","articles":[{"produit_id":1,"quantite":1}]}' > $OUT/08_client_inconnu.txt
c -X PUT $BASE/commandes/CMD-INEXISTANTE -H "Content-Type: application/json" -d '{"statut":"livré"}'   > $OUT/09_put_404.txt
c -X PUT $BASE/commandes/$REF -H "Content-Type: application/json" -d '{"statut":"nimporte"}'            > $OUT/10_put_invalide.txt
c -X DELETE $BASE/commandes/CMD-INEXISTANTE > $OUT/11_delete_404.txt
