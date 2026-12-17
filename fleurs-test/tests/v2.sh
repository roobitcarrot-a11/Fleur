#!/bin/bash
BASE=http://localhost:8000/api/v2
ID=4
REF=CMD-10062F810B
OUT=${1:-/tmp/v2_ref}
mkdir -p "$OUT"
c() { curl -s -w "\n[HTTP %{http_code}]\n" "$@"; }

# --- Lecture : enveloppe, pagination, filtre (changements 1, 4, 5) ---
c $BASE/commandes                                           > $OUT/01_liste_defaut.txt
c "$BASE/commandes?page=1&limite=2"                         > $OUT/02_page1.txt
c "$BASE/commandes?page=2&limite=2"                         > $OUT/03_page2.txt
c "$BASE/commandes?page=99&limite=2"                        > $OUT/04_page_vide.txt
c -G $BASE/commandes --data-urlencode "statut=en cours"     > $OUT/05_filtre_statut.txt

# --- Détail : champs renommés et montant en objet (changements 2, 3) ---
c $BASE/commandes/$ID                                       > $OUT/06_une_par_id.txt
c $BASE/commandes/$REF                                      > $OUT/07_une_par_ref.txt

# --- Erreurs au format v2 (changement 6) ---
c "$BASE/commandes?page=abc&limite=0&statut=nimporte"       > $OUT/08_params_invalides.txt
c $BASE/commandes/CMD-INEXISTANTE                           > $OUT/09_404.txt
c -X POST $BASE/commandes -H "Content-Type: application/json" -d '{"client_id":"x"}'   > $OUT/10_creation_invalide.txt
c -X POST $BASE/commandes -H "Content-Type: application/json" -d 'pas du json'          > $OUT/11_json_invalide.txt
c -X POST $BASE/commandes -H "Content-Type: application/json" \
  -d '{"client_id":999999,"mode_paiement":"cash","articles":[{"produit_id":1,"quantite":1}]}' > $OUT/12_client_inconnu.txt
c -X PUT $BASE/commandes/CMD-INEXISTANTE -H "Content-Type: application/json" -d '{"statut":"livré"}'  > $OUT/13_put_404.txt
c -X PUT $BASE/commandes/$REF -H "Content-Type: application/json" -d '{"statut":"nimporte"}'           > $OUT/14_put_invalide.txt
c -X DELETE $BASE/commandes/CMD-INEXISTANTE                 > $OUT/15_delete_404.txt
