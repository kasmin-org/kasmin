# Postal codes and places

One file per country: the first line says where the data come from and how old they are, every other line is `postal code, tab, place`.
Kasmin offers the place for a postal code and the postal codes for a place with them (`App\Support\Places`).
Every installation downloads newer official data (`AT`, `CH`, `LI`) every 30 days; `DE.txt` comes new only with a release of Kasmin.
Built with `php tests/ci/build-places.php`.

These data are not under the licence of Kasmin but under that of their sources:

| File | Source | Licence |
| --- | --- | --- |
| `AT.txt` | [Postal codes](https://www.data.gv.at/katalog/dataset/f76ed887-00d6-450f-a158-9f8b1cbbeebf), RTR-GmbH – data.rtr.at. Only the postal code and the place were taken over. | [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/) |
| `CH.txt`, `LI.txt` | [Official directory of towns and cities](https://www.swisstopo.admin.ch/en/official-directory-of-towns-and-cities), © swisstopo. Only the postal code and the place were taken over. | [Terms of use for free geodata](https://www.swisstopo.admin.ch/en/terms-of-use-free-geodata-and-geoservices): free use, the source must be named |
| `DE.txt` | [OpenPLZ API Data](https://github.com/openpotato/openplzapi.data), © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright). Derived database: the pairs of postal code and municipality of all streets, the one with the most streets first. | [Open Database License (ODbL) 1.0](https://opendatacommons.org/licenses/odbl/1-0/), also for `DE.txt` itself |
