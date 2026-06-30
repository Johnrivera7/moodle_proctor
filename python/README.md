# Embedded Python — Moodle Proctor

OpenCV face detection **and** Chilean ID card OCR bundled **inside** the Moodle plugin. No separate systemd service or SSH required.

## Scripts

- `face_counter.py` — counts faces and compares the live face to the enrollment reference (proctoring + liveness).
- `id_card_ocr.py` — reads a still capture of the front of a Chilean ID card. OpenCV crops each field zone, then Tesseract (`pytesseract`, language `spa`) reads RUT, surnames, names and dates. Called synchronously by the `parse_id_card` web service during enrollment. Prints a JSON object to stdout.

## Why Python lives here

Hosting panels (cPanel, Plesk, shared Moodle) often block custom services. The plugin runs `face_counter.py` via **Moodle scheduled tasks** and `id_card_ocr.py` via the enrollment web service, both through PHP `proc_open()`, same pattern as Laravel queue workers calling Python scripts.

## Tesseract OCR (server-side ID reading)

`id_card_ocr.py` needs the Tesseract binary **and** the Spanish language pack on the host:

```bash
# Debian / Ubuntu
sudo apt install tesseract-ocr tesseract-ocr-spa
```

If Tesseract is missing, enrollment automatically falls back to in-browser OCR (Tesseract.js). The admin checklist (plugin settings) shows whether server-side OCR is ready.

## Security

- `python/` and `python/venv/` are blocked from direct HTTP access (`.htaccess`, `web.config`).
- Queue folders `analysis_queue/` and `analysis_results/` on the storage path get deny guards when created.
- Job paths are validated: must be under storage root and match `job_{snapshotid}.json`.
- Subprocess arguments are passed as an **array** to `proc_open()` — no shell interpolation.
- Logs never include raw image bytes or full filesystem paths to student photos.
- Python has **no outbound network** calls; processing is local only.

## First run

1. Admin enables **Enable face analysis** + **Enable Python analysis queue** + **Use embedded Python worker**.
2. Moodle cron runs `process_queue` every minute.
3. If `python/venv/` is missing, PHP runs `venv_bootstrap.sh` (requires `python3` and `proc_open` on the server).
4. Each pending job in `{storage}/analysis_queue/` is processed; results go to `analysis_results/`.
5. Task `process_analysis_results` imports JSON into Moodle DB.

## Manual test

```bash
cd /path/to/moodle/local/moodle_proctor/python
bash venv_bootstrap.sh
./venv/bin/python face_counter.py /absolute/path/to/analysis_queue/job_42.json

# Server-side ID OCR (needs tesseract-ocr + tesseract-ocr-spa installed)
./venv/bin/python id_card_ocr.py /absolute/path/to/id_card.jpg spa
```

## Requirements

- PHP `proc_open` enabled (not disabled in `disable_functions`)
- `python3` on PATH for bootstrap
- Writable `python/venv/` (created automatically)

## External worker (legacy)

Disable **embedded Python** and use [moodle_proctor_python](https://github.com/Johnrivera7/moodle_proctor_python) systemd worker only if both share the same storage path — do not run both on the same queue simultaneously.
