# Abgleich mit swiss unihockey

`bin/sync_swiss_unihockey.php` vergleicht den Export der Spielerinnen aus dem Portal von swiss unihockey mit den Personen in
Clubhüsli und übernimmt die Abweichungen nach Rückfrage. Die Regeln stehen in der Story
`specifications/userstories/3_done/Spielerinnen_mit_swiss_unihockey_abgleichen.md`. Voraussetzung: `config/config.php`
vorhanden.

```
# 1. Probelauf: alle Vorschläge anzeigen, nichts speichern
php bin/sync_swiss_unihockey.php <export.csv> --dry-run
# 2. Abgleich: jede Änderung einzeln bestätigen
php bin/sync_swiss_unihockey.php <export.csv>
```

Optionen: `--yes` (alle Vorschläge ohne Rückfrage übernehmen), `--verbose` (auch Spielerinnen ohne Abweichung anzeigen).
Antworten auf die Rückfragen: `j` ja, `n` nein, `a` ja für alle weiteren, `s` Rest dieser Person überspringen, `q`
abbrechen.

## Datei

CSV mit Trennzeichen `;`, in UTF-8 oder Windows-1252, mit den Spalten
`Lizenznr.;Anrede;Nachname;Vorname;Geburtsdatum;Lizenz;E-Mail;Erziehungsberechtigte;Strasse;Adresszusatz;PLZ;Ort;Land;Stammdatenvalidierung`.
Der Export enthält Personendaten: nach dem Abgleich löschen und nicht ins Repository legen.

## Verhalten

* Gespeichert werden nur bestätigte Änderungen. Gelöscht wird nichts, leere Werte überschreiben nichts.
* Jede Zeile wird in einer eigenen Transaktion gespeichert. Das Skript schreibt keinen Eintrag ins Audit-Log.
* Spalte «Lizenz»: Erkannt werden Texte mit «neu», «transfer», «doppel» und «keine». Bei anderen Texten erscheint die
  Warnung «Lizenz «…» unbekannt: nicht übernommen».
* Neu angelegte Spielerinnen haben noch keine Gruppe und kein Team.
