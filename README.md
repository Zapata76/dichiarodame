# Dichiaro da me

Web application open source, locale e senza account per trasformare documenti
strutturati di broker esteri in dati verificabili per la dichiarazione fiscale
italiana.

> Stato: alpha locale in sviluppo. Il flusso guidato e il fascicolo di
> controllo coprono il perimetro fiscale documentato, ma il prodotto non è
> ancora una release stabile né sostituisce la verifica professionale.

## Principi

- I documenti originali vengono letti nel browser e non inviati al backend.
- Il workspace fiscale vive soltanto nella memoria della pagina.
- Il backend PHP è stateless, frameworkless e vincolato al loopback.
- MySQL/MyISAM contiene esclusivamente dati pubblici di riferimento.
- La continuità dipende solo dai file esportati e custoditi dall'utente.
- Non esistono login, account, pagamenti, telemetria o modalità hosted.

## Perimetro dell'alpha

La release `0.1.0-alpha.0` supporta documenti strutturati IBKR Flex CSV/XML,
anno fiscale 2025 e REDDITI PF 2026 per i perimetri RT, RM e RW esplicitamente
documentati. Riconciliazione, fonti ufficiali, scenari e output restano
tracciabili fino all'evidenza sintetica o selezionata.

Non sono supportati: trasmissione dichiarazione/F24, DEGIRO reale, API broker,
OCR/PDF, crypto, immobili esteri, cloud, account, autenticazione o pagamenti.
Un caso incompleto o non supportato rimane `REVIEW`/`BLOCKED`; `FINALIZED` non
significa validazione professionale.

## Requisiti di sviluppo

- Node.js 20.19+, 22.12+ o 24.x supportato da Angular 21;
- npm 10 o 11;
- PHP 7.4.33 con `dom`, `json`, `mbstring`, `xml`, `xmlwriter`;
- Composer 2;
- MySQL con supporto MyISAM per le tabelle di reference data.

Su questa working copy Windows il runtime di compatibilità è:

```powershell
C:\tools\php7433\php.exe -v
C:\tools\php7433\php.exe C:\tools\php7433\composer.phar --version
```

## Installazione per contributor

```powershell
npm ci
C:\tools\php7433\php.exe C:\tools\php7433\composer.phar install --no-interaction
```

Su altri sistemi sostituire il secondo comando con `composer install`.

## Verifica

```powershell
npm run lint
npm run test
npm run build
npm run contracts:check
npm run e2e
npm run accessibility:check
npm run security:runtime
npm run security:corpus
npm run benchmark:intake
C:\tools\php7433\php.exe C:\tools\php7433\composer.phar quality
C:\tools\php7433\php.exe scripts\quality.php all
```

Lo script `scripts/release-readiness.ps1` esegue il gate aggregato usando
esplicitamente PHP 7.4.33.

Da un commit pulito, la prova riproducibile reinstalla dai lockfile, compila e
avvia entrambi i runtime su loopback:

```powershell
.\scripts\test-clean-clone.ps1
```

## Avvio

Avviare il backend nel primo terminale:

```powershell
.\scripts\start-backend.ps1
```

Poi avviare Angular in un secondo terminale:

```powershell
npm run start
```

Entrambi i server sono vincolati a `127.0.0.1`. Non esporre questa applicazione
su Internet.

Il launcher PHP imposta `display_errors=Off` e disabilita l'avvio di Xdebug per
richiesta. Non sostituire Host/Origin guard, CSP o binding loopback con un proxy
pubblico.

Per inizializzare esclusivamente le tabelle MyISAM di reference data, copiare
`.env.example` in una configurazione locale non versionata, impostare le
variabili nel processo e lanciare:

```powershell
C:\tools\php7433\php.exe .\scripts\migrate.php
```

Per importare serie annuali pubbliche Banca d'Italia, indicare sempre anno e
valute (nessun anno corrente viene dedotto):

```powershell
C:\tools\php7433\php.exe .\scripts\import-reference-rates.php `
  --year=2025 --currencies=USD,GBP,CHF
```

## Contratti e fonti versionati

Gli schemi JSON condivisi sono in `shared/schemas/`, le regole fiscali annuali
in `shared/rules/`, i mapping REDDITI in `shared/forms/` e le sole fixture
pubbliche sintetiche in `shared/fixtures/`.

## Privacy operativa e artifact

- selezione e parsing dei documenti avvengono nel browser worker;
- workspace e risultati vivono in RAM;
- PHP non dispone di un repository fiscale;
- gli export sono byte array generati in memoria e scaricati esplicitamente;
- `.ddmcase` e `.ddmstate` cifrati sono l'unica continuità applicativa;
- chiudere senza esportare causa perdita irreversibile del lavoro;
- la passphrase non è recuperabile;
- il clear è best-effort, non cancellazione forense.

Il gate genera `artifacts/sbom.spdx.json` package-level e
`artifacts/SHA256SUMS`. Da un commit pulito:

```powershell
C:\tools\php7433\php.exe scripts\build_release_artifact.php
C:\tools\php7433\php.exe scripts\build_sbom.php
C:\tools\php7433\php.exe scripts\build_checksums.php
C:\tools\php7433\php.exe scripts\verify_release_artifacts.php
```

Senza una chiave maintainer il manifest dichiara onestamente `UNSIGNED`.
Gli audit online npm/Composer comunicano metadata dei lockfile ai registri:
eseguirli localmente solo dopo aver accettato tale divulgazione.

## Licenza e responsabilità

Il codice è distribuito secondo `AGPL-3.0-only`. Leggere
[`DISCLAIMER.md`](DISCLAIMER.md): il progetto non sostituisce un professionista
abilitato e non trasmette dichiarazioni o pagamenti.
