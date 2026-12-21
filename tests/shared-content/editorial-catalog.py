"""Exercise the local editorial importer without downloading artwork or using editorial copy."""
import base64
import csv
from io import BytesIO
import json
from pathlib import Path
import runpy
from tempfile import TemporaryDirectory
import unittest
from unittest.mock import patch
import zipfile


module = runpy.run_path(str(Path(__file__).resolve().parents[2] / "tools/prepare-editorial-catalog.py"))
records = json.loads(module["CATALOG"].read_text(encoding="utf-8"))


class EditorialCatalog(unittest.TestCase):
    def setUp(self):
        directory = TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        self.first = Path(directory.name) / "first.txt"
        self.second = Path(directory.name) / "second.txt"
        self.archive = Path(directory.name) / "catalog.zip"

    def test_title_coverage_and_images(self):
        self.assertEqual(len(records), 74)
        self.assertEqual(sum(r["type"] == "msc_movie" for r in records), 36)
        self.assertEqual(sum(r["type"] == "msc_show" for r in records), 38)
        self.assertEqual(len({r["fields"]["external_ids"]["imdb"] for r in records}), 74)
        self.assertEqual(len({r["poster"]["sha256"] for r in records}), 74)
        for r in records:
            self.assertNotIn("listical_blurb", r["fields"])
            self.assertTrue(r["fields"]["content"] and r["fields"]["genres"])
            self.assertGreater(r["poster"]["height"], 600)
            self.assertEqual(len(base64.b64decode(r["poster"]["rgb8"], validate=True)), 192)
            self.assertIn(r["fields"]["external_ids"]["imdb"], r["poster"]["page"])
            self.assertRegex(r["poster"]["source"], r"^https://m\.media-amazon\.com/images/M/[A-Za-z0-9_@-]+\._V1_\.jpg$")

    def test_round_trip(self):
        lines = []
        expected = {}
        for i, r in enumerate(records):
            title = r["fields"]["title"].replace("'", "’")
            if title == "The Pitt":
                title += " S2"
            if title == "Moana":
                title += " (Live Remake)"
            paragraphs = [f"Paragraph {i}", "Another & more"] if i < 56 else []
            lines.append("\r\n\r\n".join(["- " + title, *paragraphs]))
            expected[r["fields"]["external_ids"]["imdb"]] = paragraphs
        self.first.write_text("\r\n\r\n".join(["2026-27 Shows", *lines[:30]]), encoding="utf-8-sig")
        self.second.write_text("\n\n".join([*lines[30:54], "Top 10 Movies (by rating)", *lines[54:]]), encoding="utf-8")
        result = module["read_exports"]([self.second, self.first], records)
        self.assertEqual(result, expected)
        output = self.archive.with_suffix(".csv")
        module["write_csv"](output, records, result)
        with output.open(encoding="utf-8-sig", newline="") as stream:
            rows = list(csv.DictReader(stream))
        self.assertEqual(len(rows), 74)
        self.assertEqual(sum(bool(row["listical_blurb"]) for row in rows), 56)
        self.assertNotIn("additional_metadata", rows[0])
        self.assertIn("<p>Another &amp; more</p>", rows[0]["listical_blurb"])
        self.assertTrue(all(row["poster"].startswith("https://") for row in rows))
        with self.assertRaises(FileExistsError):
            module["write_csv"](output, records, result)
        module["build_archive"](self.archive, records, result, lambda r: b"\xff\xd8\xfftest\xff\xd9")
        with zipfile.ZipFile(self.archive) as package:
            self.assertEqual(json.loads(package.read("blurbs.json")), expected)
            self.assertEqual(set(package.namelist()), {"blurbs.json"} | {f"posters/{k}.jpg" for k in expected})

    def test_confirmed_match_limits_archive_and_download(self):
        imdb = "tt37287335"
        self.first.write_text("\n".join("- " + r["fields"]["title"] for r in records), encoding="utf-8")
        self.second.write_text("", encoding="utf-8")
        target = "--match=" + imdb + ":123"
        argv = ["prepare", str(self.first), str(self.second), target, "--check"]

        def inspect(command, cwd):
            self.assertEqual(command[:3], ["sh", "bin/shared-content.sh", "catalog-import"])
            self.assertEqual(command[4:], [target, "--check"])
            with zipfile.ZipFile(command[3]) as archive:
                self.assertEqual(set(archive.namelist()), {"blurbs.json", f"posters/{imdb}.jpg"})
                self.assertEqual(json.loads(archive.read("blurbs.json")), {imdb: []})
            return module["subprocess"].CompletedProcess(command, 0)

        with patch("sys.argv", argv), patch("subprocess.run", side_effect=inspect) as run, \
                patch("urllib.request.urlopen", return_value=BytesIO(b"\xff\xd8\xfftest\xff\xd9")) as fetch:
            self.assertEqual(module["main"](), 0)
            run.assert_called_once()
            fetch.assert_called_once()
            expected = next(r["poster"]["source"] for r in records if r["fields"]["external_ids"]["imdb"] == imdb)
            self.assertEqual(fetch.call_args.args[0].full_url, expected.replace("_V1_.jpg", "_V1_UX600_.jpg"))

    def test_reject_errors(self):
        for text, error in [("- The Pitt\n- The Pitt S2", "Duplicate"), ("- Unknown title", "Unrecognized"), ("- Moana", "Missing titles")]:
            self.first.write_text(text, encoding="utf-8")
            with self.assertRaisesRegex(ValueError, error):
                module["read_exports"]([self.first], records)
        with self.assertRaisesRegex(ValueError, "complete JPEG"):
            module["build_archive"](self.archive, records[:1], {}, lambda r: b"error page")


if __name__ == "__main__":
    unittest.main()
