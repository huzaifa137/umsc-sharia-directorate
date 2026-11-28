# Optional demo images

The demo seeders (`php artisan db:seed --class=DemoDataSeeder`) work without any images:
photo columns are simply left empty, which every screen already handles.

To give the demo records real photographs or scanned documents, drop files here, then re-run the seeder.
Names are `{slot}-{NN}.jpg|jpeg|png|webp`, where NN is 01-10 (the record's position in its module):

| Folder         | Slots                                        |
|----------------|----------------------------------------------|
| `nikah/`       | `groom-01.jpg`, `bride-01.jpg` ...           |
| `divorce/`     | `groom-01.jpg`, `bride-01.jpg` ...           |
| `inheritance/` | `death-certificate-01.jpg`, `family-tree-01.jpg` ... |
| `guardianship/`| `ward-01.jpg`, `guardian-01.jpg`, `birth-certificate-01.jpg` ... |

Files are copied to `storage/app/public/demo/{module}/` (run `php artisan storage:link` once) and
deleted again on the next re-run, so the folder never fills up. Use only photographs you have
permission to use; do not use pictures of real, identifiable people.
