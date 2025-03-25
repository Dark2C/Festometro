# Festometro

**Festometro** è una semplice web app realizzata in PHP per tenere traccia delle ferie, dei permessi (ROL) e delle festività in modo facile e veloce.

![Screenshot dell'applicazione](screenshot.png)

## Caratteristiche principali

- **Semplicità d'uso**: Un'unica pagina PHP che può essere caricata su qualsiasi spazio web che supporti PHP. Non è necessario configurare un database, tutto viene gestito tramite il file stesso, che può quindi essere facilmente trasferito o condiviso.
- **Gestione ferie e permessi**: Puoi aggiungere, modificare o rimuovere i giorni di ferie, permessi e festività in modo rapido, visualizzando le ore residue e quelle utilizzate.
- **Login opzionale**: Per una maggiore sicurezza, puoi attivare un sistema di login tramite password (gestito tramite hash bcrypt), che ti permette di proteggere l'accesso all'applicazione.
- **Interfaccia chiara**: L'applicazione offre un'interfaccia user-friendly per visualizzare il calendario del mese, selezionare le date e gestire le tue ferie o permessi.

## Come funziona

1. **Caricamento del file**: Per utilizzare Festometro, basta caricare il file `.php` su uno spazio web che supporti PHP. Non è necessario alcun database esterno.
   
2. **Personalizzazione della password**: Se desideri attivare la protezione con password, basta inserire un hash bcrypt della tua password nel file. Puoi generare un hash bcrypt facilmente utilizzando strumenti online, come [bcrypt-generator.com](https://bcrypt-generator.com/). Una volta generato l'hash, copialo e incollalo nel file PHP al posto del commento dove è indicato.

3. **Tracciamento ferie e permessi**: Una volta configurato, puoi iniziare a gestire le tue ferie e permessi. L'app ti permetterà di tenere traccia del saldo delle ore ROL e ferie, nonché di registrare le festività, utilizzando un semplice calendario interattivo.

## Struttura del file

L'app è progettata per essere il più semplice possibile. Non ci sono dipendenze esterne e non è necessario configurare un database. Tutto ciò che devi fare è caricare il file su un server PHP compatibile e iniziare a utilizzarlo.

## Come aggiungere ferie e permessi

1. Accedi all'app (se il login è attivo).
2. Seleziona un giorno dal calendario.
3. Inserisci le informazioni relative a ferie, permessi (ROL) o festività.
4. Le modifiche verranno salvate automaticamente nel file e il calendario verrà aggiornato di conseguenza.