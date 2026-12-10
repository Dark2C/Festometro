# Festometro

Calendario personale per ferie, permessi e festività in un unico file PHP. L'interfaccia riprende la grafica originale: navbar blu, selettori Mese/Anno, badge dei saldi, calendario a celle colorate e footer scuro. Non sono necessarie librerie esterne o database.

![Calendario con dati dimostrativi](screenshot.png)

## Installazione e aggiornamento

PHP 8.2 o successivo consigliato; sessioni attive e permessi di scrittura per il processo PHP sul file e sulla cartella (il salvataggio sostituisce atomicamente il file). Per uso su Internet, usa HTTPS e configura l'eventuale password bcrypt in `$init_params`. L'app è personale: evita modifiche contemporanee da più schede o dispositivi.

**Non sovrascrivere il file in uso senza un backup: contiene le tue registrazioni.**

- Se hai già la versione con esportazione, usa Esporta tutto nella modale di esportazione per un backup completo, installa il nuovo file, riporta l'eventuale password e importa il JSON. Se i conteggi differiscono, scegli **Usa i riferimenti dell'import** per ripristinare quelli del backup. Se coincidono, l'unione è automatica (salvo conflitti per data). I backup con il vecchio schema a sei campi sono convertiti automaticamente.
- Dalla versione originale, conserva una copia del file, riporta la configurazione `$init_params` (compresa l'eventuale password) e copia il blocco `$values = ...;` compreso tra `//REPLACE FROM HERE` e `//REPLACE TO HERE` nel blocco corrispondente della nuova versione. Mantieni i marcatori. In alternativa, dalla console del browser copia `JSON.stringify(conditions, null, 2)` in un file JSON e importalo nel nuovo Festometro, scegliendo i riferimenti dell'import se il confronto dei saldi rileva differenze. In Chromium puoi usare `copy(JSON.stringify(conditions, null, 2))` per copiare negli appunti.

## Tipologie di permesso

Apri **Strumenti → Tipologie di permesso**. ROL (verde), Ferie (rosa) e Festività (rosso) sono le tipologie iniziali. Nome e colore sono modificabili per tutte e tre. Festività rimane obbligatoria e senza saldo. Le altre tipologie possono essere eliminate solo se non hanno registrazioni associate; la cancellazione comporta la perdita del loro saldo e richiede conferma.

Usa **+ Aggiungi tipologia** per creare una nuova categoria. Seleziona un colore e scegli se gestire saldo iniziale e maturazione mensile. Il saldo iniziale si riferisce alla data di partenza mostrata nella modale, non al mese che stai visualizzando. Modificare maturazione o saldo ricalcola retroattivamente i saldi dalla data di partenza. Per un monte ore fisso, imposta la maturazione a zero. Disattivare la gestione del saldo azzera saldo e maturazione al salvataggio; conserva le giornate. Per i mesi precedenti al riferimento, i saldi vengono ricavati a ritroso con la stessa maturazione. Le categorie senza saldo appaiono nel calendario e nella legenda, ma non tra i saldi e le ore usate. La rinomina e il cambio colore mantengono le registrazioni perché ogni categoria ha un identificativo stabile.

![Modale di gestione delle tipologie](tipologie.png)

## Calendario e strumenti

- Con il focus sul mese, Freccia giù da dicembre passa a gennaio dell'anno seguente; Freccia su da gennaio passa a dicembre dell'anno precedente. Funziona anche nelle modali di consolidamento ed esportazione.
- Seleziona una giornata per impostare tipologia, ore e note. Rimane il modello originale con una registrazione per giorno. Il saldo rappresenta l'apertura del mese, mentre le ore usate sono quelle del mese selezionato.
- **Consolida calendario:** scegli un nuovo mese successivo alla data di riferimento. Vengono ricalcolati i saldi di tutte le tipologie con saldo, includendo maturazioni e utilizzi anteriori al nuovo mese. Le registrazioni anteriori vengono eliminate, le altre restano. I mesi precedenti restano modificabili: inserire una giornata anteriore estende il riferimento a ritroso, preservando il saldo precedente prima di applicare il nuovo consumo. Esporta un backup prima di procedere.
- **Esporta in JSON:** scegli il mese/anno di inizio e fine (inclusi), oppure premi **Esporta tutto** per un backup completo. Il periodo proposto va dalla data di riferimento fino almeno al mese corrente e all'ultima registrazione. L'esportazione parziale include tutte le tipologie e i saldi di apertura ricalcolati al primo mese scelto, ma solo le registrazioni dell'intervallo. Il mese iniziale può precedere la data di riferimento: il saldo di apertura viene ricavato a ritroso. Il JSON parziale include anche `periodoEsportazione` (`dal` e `al`, mesi inclusi), così l'import può integrare l'evoluzione con le registrazioni locali fuori intervallo. Il formato del backup completo resta invariato; i nuovi file parziali vanno importati con questa versione o una successiva. Non modifica il calendario; la password non è inclusa. Un JSON parziale può essere reimportato senza eliminare le registrazioni fuori intervallo; non impone un limite alla navigazione futura. Per includere tutte le registrazioni usa Esporta tutto.

  ![Modale di esportazione](export.png)
- **Importa da JSON:** accetta i backup completi, i file parziali e il formato legacy a sei campi. Verifica le date, le tipologie, i valori numerici e le date duplicate. Confronta per ogni tipologia comune il saldo effettivo alla data odierna: saldo iniziale più maturazioni mensili fino all'apertura del mese, meno i consumi fino a oggi (le giornate future non entrano nel confronto). Una differenza di almeno 0,005 ore, di maturazione mensile o di gestione del saldo richiede una scelta. Per i file parziali con periodo dichiarato, il confronto usa le registrazioni locali fuori intervallo, se disponibili; i vecchi JSON parziali non dichiarano il periodo e vengono confrontati sulla base delle sole informazioni contenute nel file. Non è possibile ricostruire consumi mancanti che non compaiono né nel file né nel calendario locale.
  - Se i conteggi coincidono e non ci sono conflitti sulle date, l'unione viene salvata direttamente, senza conferma.
  - Se differiscono, scegli **Usa i riferimenti dell'import** (saldi iniziali e maturazioni del file, evoluti con il calendario unito) oppure **Adatta i conteggi a ritroso** (saldi effettivi odierni e maturazioni locali invariati, saldi iniziali ricavati dal calendario unito). Le tipologie presenti solo in locale mantengono il proprio saldo attuale; le nuove tipologie assumono le impostazioni del file. Il riferimento viene anticipato quando necessario per includere tutte le registrazioni.
  - Le date mancanti vengono aggiunte, le date duplicate con tipologia e ore identiche non vengono replicate (si conservano le note locali non vuote). Se una data ha tipologia od ore diverse, si deve scegliere la versione da mantenere anche quando i saldi complessivi coincidono. Annullando una scelta non viene salvata alcuna modifica. La password resta invariata.
  - Tutte le registrazioni diventano parte del calendario e sono modificabili. I vecchi storici vengono riallineati al primo mese registrato senza addebitare due volte i consumi già consolidati.

  ![Modale di importazione con conflitto](import.png)

## Verifiche

Questa revisione è stata verificata con `php -l`, test numerici JavaScript e Chromium: confronto alla data odierna, esclusione dei consumi futuri, saldo a ritroso, unione automatica, scelta tra riferimenti importati e saldi locali, conflitti per data, reimportazione senza duplicati, modifica delle giornate passate, migrazione dello storico e download di JSON completi/parziali. I salvataggi e la rilettura sono stati verificati su una copia con server PHP locale: a causa delle restrizioni di navigazione del browser di prova, HTML e richieste di salvataggio sono stati inoltrati al server locale dal test. L'hosting di destinazione non è stato verificato. Gli screenshot mostrano esclusivamente dati di esempio; il file PHP distribuito conserva i valori iniziali di default.

Progetto originale di [Ciro Ciampaglia](https://cirociampaglia.it).
