| Commande | Rôle |
|---|---|
| `php -S localhost:8000 -t public` | Lance le serveur (dans un autre terminal). Sans lui, `curl` donne `HTTP 000`. |
| `curl -i http://localhost:8000/api/v1/commandes` | Vérifie que l'API répond (200 + JSON). |
| `git stash push -- app` | Met de côté vos modifications du dossier `app/`. Le code revient à son état d'origine. |
| `bash tests/v1.sh /tmp/v1_ref` | Prend la **photo de référence** avec le code d'origine, dans `/tmp/v1_ref`. |
| `git stash pop` | Récupère vos modifications. |
| `head -c 300 /tmp/v1_ref/01_liste.txt` | Contrôle que la référence contient du vrai JSON, pas du vide. |
| `bash tests/v1.sh /tmp/v1_new` | Prend la **photo après** modification, dans `/tmp/v1_new`. |
| `diff -r /tmp/v1_ref /tmp/v1_new` | Compare les deux dossiers fichier par fichier. Aucune sortie signifie qu'ils sont identiques. |