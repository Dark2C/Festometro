<?php
$init_params = array(
  'conditions' => array(
    'rol' => 0,
    'ferie' => 0,
    'incrementoRolMensile' => 8.666666,
    'incrementoFerieMensile' => 13.333333,
    'dataRiferimento' => date("Y-m-01\T12:00:00.000\Z"), // primo giorno del mese corrente
  ),
  //'password' => 'bcrypt hash of the password', // decommenta per abilitare il login
);

// NON MODIFICARE DA QUI

session_start();

if (isset($_GET['logout'])) {
  session_unset();
  session_destroy();
}

if (array_key_exists('password', $init_params) && (!array_key_exists('logged', $_SESSION) || !$_SESSION['logged'])) {
  if (isset($_POST['password']) && password_verify($_POST['password'], $init_params['password'])) {
    $_SESSION['logged'] = true;
  } else {
?>
    <!DOCTYPE html>
    <html lang="it">

    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>Festometro - Login</title>
      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
      <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    </head>

    <body class="bg-light">
      <div class="container mt-5">
        <div class="row justify-content-center">
          <div class="col-md-4">
            <div class="card">
              <div class="card-header text-center bg-primary text-white">
                <h4>Accedi a Festometro</h4>
              </div>
              <div class="card-body">
                <form action="" method="POST">
                  <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password" placeholder="Inserisci la password" required>
                    <?php if (isset($_POST['password'])) { ?>
                      <div class="invalid-feedback" style="display: block;">Password errata</div>
                    <?php } ?>
                  </div>
                  <button type="submit" class="btn btn-primary w-100">Accedi</button>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </body>

    </html>
<?php
    exit();
  }
}
?>
<!DOCTYPE html>
<html lang="it">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Festometro</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

  <script>
    let conditions = <?php
                      //REPLACE FROM HERE
                      $values = array(
                        'rol' => $init_params['conditions']['rol'],
                        'ferie' => $init_params['conditions']['ferie'],
                        'incrementoRolMensile' => $init_params['conditions']['incrementoRolMensile'],
                        'incrementoFerieMensile' => $init_params['conditions']['incrementoFerieMensile'],
                        'dataRiferimento' => $init_params['conditions']['dataRiferimento'],
                        'feste' => array(),
                      );
                      //REPLACE TO HERE
                      $values['feste'] = array_values($values['feste']);

                      if ($_SERVER["REQUEST_METHOD"] == "POST") {
                        $json = file_get_contents('php://input');
                        $conditions = json_decode($json, true);
                        $conditions = isset($conditions) ? $conditions : [];

                        // mi assicuro che la struttura delle condizioni sia corretta
                        $err = count($conditions) != 6
                          || !array_key_exists("rol", $conditions) || !is_numeric($conditions["rol"])
                          || !array_key_exists("ferie", $conditions) || !is_numeric($conditions["ferie"])
                          || !array_key_exists("incrementoRolMensile", $conditions) || !is_numeric($conditions["incrementoRolMensile"])
                          || !array_key_exists("incrementoFerieMensile", $conditions) || !is_numeric($conditions["incrementoFerieMensile"])
                          || !array_key_exists("dataRiferimento", $conditions) || !is_string($conditions["dataRiferimento"]) || !strtotime($conditions["dataRiferimento"])
                          || !array_key_exists("feste", $conditions) || !is_array($conditions["feste"]);
                        if (!$err) {
                          foreach ($conditions["feste"] as $festa) {
                            $err = !is_array($festa) || count($festa) != 4
                              || !array_key_exists("date", $festa) || !is_string($festa["date"]) || !strtotime($festa["date"])
                              || !array_key_exists("hours", $festa) || !is_numeric($festa["hours"])
                              || !array_key_exists("type", $festa) || !is_string($festa["type"]) || !in_array($festa["type"], ["rol", "ferie", "festa"])
                              || !array_key_exists("notes", $festa) || !is_string($festa["notes"]);
                            if ($err) {
                              break;
                            }
                          }
                        }
                        // applico le modifiche solo se non ci sono errori
                        if (!$err) {
                          $lines = file(__FILE__);
                          $before = array_slice($lines, 0, array_search("//REPLACE FROM HERE", array_map("trim", $lines)) + 1);
                          $after = array_slice($lines, array_search("//REPLACE TO HERE", array_map("trim", $lines)));
                          $newValues = '$values = ' . var_export($conditions, true) . ";\n";
                          $newFile = array_merge($before, [$newValues], $after);
                          file_put_contents(__FILE__, implode("", $newFile));
                        }
                      }
                      echo json_encode($values);
                      ?>;
  </script>
  <style>
    .content {
      flex: 1;
    }
    
    td {
      cursor: pointer;
    }

    td:nth-child(6) {
      color: blue;
      font-weight: bold;
    }

    td:nth-child(7) {
      color: red;
      font-weight: bold;
    }

    td:hover {
      background-color: #f8f9fa;
    }

    .modal-header {
      background-color: #007bff;
      color: white;
    }
  </style>
</head>

<body class="bg-light d-flex flex-column min-vh-100">
  <!-- Navbar -->
  <nav class="navbar navbar-dark bg-primary">
    <div class="container-fluid">
      <span class="navbar-brand">Festometro</span>
      <?php if (array_key_exists('logged', $_SESSION) && $_SESSION['logged']) { ?>
        <form>
          <input type="hidden" name="logout" value="1">
          <button type="submit" class="btn btn-light">Logout</button>
        </form>
      <?php } ?>
    </div>
  </nav>

  <div class="container mt-4 flex-grow-1">
    <div class="row text-center">
      <div class="col-md-4">
        <label for="mese" class="form-label">Mese</label>
        <select id="mese" class="form-select" onchange="goToMonth();">
          <script>
            ["Gennaio", "Febbraio", "Marzo", "Aprile", "Maggio", "Giugno",
              "Luglio", "Agosto", "Settembre", "Ottobre", "Novembre", "Dicembre"
            ]
            .forEach((mese, index) => document.write(`<option value='${index}'>${mese}</option>`));
          </script>
        </select>
      </div>
      <div class="col-md-4">
        <label for="anno" class="form-label">Anno</label>
        <input type="number" id="anno" class="form-control" min="<?php
                                                                  // prende l'anno più vecchio tra le feste, se non ci sono feste prende l'anno corrente -1
                                                                  $minYear = date("Y") - 1;
                                                                  if (count($values["feste"]) > 0) {
                                                                    $minYear = date("Y");
                                                                    foreach ($values["feste"] as $festa) {
                                                                      $year = intval(substr($festa["date"], 0, 4));
                                                                      if ($year < $minYear) {
                                                                        $minYear = $year;
                                                                      }
                                                                    }
                                                                  }
                                                                  echo $minYear;
                                                                  ?>" onchange="goToMonth();">
      </div>
      <div class="col-md-4">
        <label class="form-label">Saldo</label>
        <div>
          <span class="badge bg-success">ROL: <span id="rol">0</span></span>
          <span class="badge bg-danger">Ferie: <span id="ferie">0</span></span>
        </div>
      </div>
    </div>

    <p class="text-center text-muted mt-2">
      Usati: <span id="usedRol" class="text-primary">0</span> ore (ROL),
      <span id="usedFerie" class="text-danger">0</span> ore (Ferie)
    </p>

    <div class="table-responsive">
      <table class="table table-bordered text-center mt-3" id="calendar">
        <thead class="table-dark">
          <tr>
            <th>LUN</th>
            <th>MAR</th>
            <th>MER</th>
            <th>GIO</th>
            <th>VEN</th>
            <th class="text-primary">SAB</th>
            <th class="text-danger">DOM</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
    </div>
  </div>

  <!-- Modale per impostare ferie/ROL -->
  <div class="modal fade" id="setRolFerieModal" tabindex="-1">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Imposta ROL/Ferie</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p>Data selezionata: <b id="selectedDate"></b></p>
          <input type="hidden" id="selectedDateHidden">
          <div class="mb-3">
            <label for="rolFerie" class="form-label">Motivazione</label>
            <select id="rolFerie" class="form-select">
              <option value="rol">ROL</option>
              <option value="ferie">Ferie</option>
              <option value="festa">Festività</option>
              <option value="delete">Elimina</option>
            </select>
          </div>
          <div class="mb-3">
            <label for="hours" class="form-label">Ore</label>
            <input type="number" id="hours" class="form-control" step="0.25" min="0.25" max="8" value="8">
          </div>
          <div class="mb-3">
            <label for="notes" class="form-label">Note</label>
            <textarea id="notes" class="form-control" rows="3"></textarea>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-primary" onclick="setRolFerie();">Salva</button>
          <button class="btn btn-secondary" data-bs-dismiss="modal">Chiudi</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    document.getElementById("anno").value = new Date().getFullYear();
    document.getElementById("mese").value = new Date().getMonth();
    goToMonth();

    function toggleFesta(td) {
      let date = `${document.getElementById("anno").value}-${(parseInt(document.getElementById("mese").value) + 1).toString().padStart(2, '0')}-${td.innerText.padStart(2, '0')}`;
      document.getElementById("selectedDate").innerText = date;
      document.getElementById("selectedDateHidden").value = date;
      const currentValue = conditions.feste.filter(f=>f.date==date)[0];
      document.getElementById('rolFerie').value = currentValue?.type ?? "rol";
      document.getElementById('hours').value = currentValue?.hours ?? 8;
      document.getElementById('notes').value = currentValue?.notes ?? "";
      new bootstrap.Modal(document.getElementById('setRolFerieModal')).show();
    }

    function monthsNumber(startDate, endDate) {
      var start = new Date(startDate);
      var end = new Date(endDate);
      var months = 0;
      while (start <= end) {
        months++;
        start.setMonth(start.getMonth() + 1);
      }
      return months;
    }

    function goToMonth() {
      var month = parseInt(document.getElementById("mese").value);
      var year = parseInt(document.getElementById("anno").value);
      var date = new Date(year, month, 1);
      var firstDay = (date.getDay() + 6) % 7; // Converte la domenica in ultimo giorno
      var daysInMonth = new Date(year, month + 1, 0).getDate();

      var tbody = document.querySelector("#calendar tbody");
      tbody.innerHTML = "";
      var tr = document.createElement("tr");

      // Aggiungi celle vuote prima del primo giorno del mese
      for (var i = 0; i < firstDay; i++) {
        tr.appendChild(document.createElement("td"));
      }

      // Popola il calendario con i giorni del mese
      for (var i = 1; i <= daysInMonth; i++) {
        var td = document.createElement("td");
        td.innerHTML = i;
        td.onclick = function() {
          toggleFesta(this);
        };

        // Controlla se il giorno è presente in conditions.feste
        let giornoCompleto = `${year}-${(month + 1).toString().padStart(2, '0')}-${i.toString().padStart(2, '0')}`;

        conditions.feste.forEach(function(festa) {
          if (festa.date === giornoCompleto) {
            if (festa.type === "rol") {
              td.style.backgroundColor = "lightgreen";
            } else if (festa.type === "ferie") {
              td.style.backgroundColor = "#faa";
            } else if (festa.type === "festa") {
              td.style.backgroundColor = "red";
            }
          }
        });

        tr.appendChild(td);

        if (tr.children.length == 7) {
          tbody.appendChild(tr);
          tr = document.createElement("tr");
        }
      }

      if (tr.children.length > 0) {
        tbody.appendChild(tr);
      }

      aggiornaSaldo(date);
    }


    function computeRolFerie(toMonth) {
      let months = monthsNumber(conditions.dataRiferimento, toMonth);

      let rol = conditions.rol + months * conditions.incrementoRolMensile;
      let ferie = conditions.ferie + months * conditions.incrementoFerieMensile;

      let usedRol = 0;
      let usedFerie = 0;
      const dataRiferimento = new Date(conditions.dataRiferimento);

      // Sottrai i giorni di ferie/rol già usati
      conditions.feste.forEach(function(festa) {
        let dataFesta = new Date(festa.date + "T12:00:00.000Z");
        if (dataFesta >= dataRiferimento && dataFesta <= toMonth) {
          if (festa.type == "rol") {
            rol -= festa.hours;
          } else if (festa.type == "ferie") {
            ferie -= festa.hours;
          }
        }
      });

      toMonth = new Date(toMonth.getFullYear(), toMonth.getMonth() + 1, 0, 12);

      conditions.feste.forEach(function(festa) {
        let dataFesta = new Date(festa.date + "T12:00:00.000Z");
        if (dataFesta.getMonth() == toMonth.getMonth() && dataFesta.getFullYear() == toMonth.getFullYear()) {
          if (festa.type == "rol") {
            usedRol += festa.hours;
          } else if (festa.type == "ferie") {
            usedFerie += festa.hours;
          }
        }
      });

      return {
        "rol": rol,
        "ferie": ferie,
        "usedRol": usedRol,
        "usedFerie": usedFerie
      };
    }

    // Funzione per aggiornare il saldo ROL/Ferie
    function aggiornaSaldo(date) {
      let saldo = computeRolFerie(date);
      document.getElementById("rol").innerText = saldo.rol.toFixed(2);
      document.getElementById("ferie").innerText = saldo.ferie.toFixed(2);
      document.getElementById("usedRol").innerText = saldo.usedRol.toFixed(2);
      document.getElementById("usedFerie").innerText = saldo.usedFerie.toFixed(2);
    }

    function setRolFerie() {
      let giorno = document.getElementById("selectedDateHidden").value;
      let ore = document.getElementById("hours").value;
      let motivazione = document.getElementById("rolFerie").value;
      let note = document.getElementById("notes").value;

      // Trova se esiste già un record per quel giorno
      const festaIndex = conditions.feste.findIndex(festa => festa.date === giorno);

      // Se esiste, lo rimuove
      if (festaIndex !== -1) {
        conditions.feste.splice(festaIndex, 1);
      }

      // Se l'utente non ha selezionato "delete", aggiunge il nuovo evento
      if (motivazione !== "delete") {
        conditions.feste.push({
          "date": giorno,
          "hours": parseFloat(ore),
          "type": motivazione,
          "notes": note
        });
      }

      // Salva i dati nel file PHP con una fetch POST
      fetch(window.location.href, {
        method: "POST",
        headers: {
          "Content-Type": "application/json"
        },
        body: JSON.stringify({
          ...conditions,
          feste: conditions.feste.sort((a, b) => a.date.localeCompare(b.date))
        })
      }).then(_ => {
        goToMonth(); // Ricarica il calendario aggiornato
      });

      // Chiude la modale dopo il salvataggio
      var modal = bootstrap.Modal.getInstance(document.getElementById('setRolFerieModal'));
      modal.hide();
    }
  </script>
  <footer class="bg-dark text-white text-center py-3">
    Made with <span style="color: red;">&hearts;</span> by <a href="https://cirociampaglia.it" class="text-white" target="_blank" rel="noopener noreferrer">Ciro Ciampaglia</a>
  </footer>
</body>

</html>
