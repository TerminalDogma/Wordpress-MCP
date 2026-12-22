"""Build offline import fixtures using the same parser and photo cache as the live command."""
import gzip
from hashlib import sha256
from importlib.util import module_from_spec, spec_from_file_location
import json
from pathlib import Path
import sys
from tempfile import TemporaryDirectory
from unittest.mock import patch
from urllib.error import HTTPError, URLError

root = Path(__file__).resolve().parents[2]
spec = spec_from_file_location("stage", root / "tools/stage-dogtime-breeds.py")
stage = module_from_spec(spec)
spec.loader.exec_module(stage)
tool = vars(stage)
cache = Path(sys.argv[1])
cache.mkdir(parents=True, exist_ok=True)
cache.chmod(0o755)
slugs = tool["directory"]("""<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<url><loc>https://dogtime.com/dog-breeds/beagle</loc></url>
<url><loc>https://dogtime.com/dog-breeds/fixture-dog</loc></url>
<url><loc>https://dogtime.com/dog-breeds/poodle</loc></url></urlset>""")
assert slugs == ["beagle", "fixture-dog", "poodle"]
base = "https://dogtime.com/wp-content/uploads/sites/12/"
hero = base + "one.jpg?w=1024"
image = base + "two.jpg"
stars = '<span class="xe-breed-star xe-breed-star--selected">★</span>'
classic = f"""
<h2>Quick Facts</h2><ul><li>Origin: Example</li><li>Size: Small</li></ul>
<figure class="wp-block-gallery"><figure><img src="{image}" alt="Gallery"></figure></figure>
<div class="xe-breed-card">
<summary><h4 class="xe-breed-characteristics-list__heading">Shedding in Dogs</h4>{stars}</summary>
<summary><h4 class="xe-breed-characteristics-list__heading">Kid-Friendly Dog Breeds</h4>{stars * 5}</summary>
<div class="xe-breed-characteristics-list__item-description"><img src="{base}unrelated.jpg"></div>
<div class="xe-breed-card__description-field"><h3 class="xe-breed-card__description-field-title">Beagle Health</h3>
<div class="xe-breed-card__description-field-content"><p>Health section</p></div></div></div>"""
editorial = '<h2>What is a fixture dog?</h2><p>Editorial overview</p>'
tool["save"](cache / "directory.json", json.dumps(slugs).encode())
for slug, title, sections in zip(slugs, ("Beagle", "Fixture Dog", "Poodle"), (classic, editorial, editorial)):
    page = f"""<figure class="wp-block-post-featured-image"><img src="{hero}" alt="Lead"><figcaption>Photo credit</figcaption></figure>
        <h1 class="wp-block-post-title">{title}</h1><div class="entry-content">
        <p>Introduction <a href="/dog-breeds/beagle">Beagle</a></p>
        <div class="wp-block-xwp-curated-content">Unrelated news</div><script>omit()</script>{sections}</div>
        <section class="xe-breed-statistics"><h6 class="breed-statistics-title">Dog Breed Group</h6>
        <h5 class="breed-statistics-description">Mixed Breed Dogs</h5></section>"""
    record = tool["parse"](slug, page)
    assert record["fields"]["breed_group"] == "Mixed Breed"
    assert "Unrelated news" not in str(record) and "omit()" not in str(record)
    assert record["lead"] == dict(url=hero, alt="Lead", credit="Photo credit")
    if sections == classic:
        assert len(record["media"]) == 2 and record["fields"]["size"] == "Small"
        assert "Health section" in record["fields"]["health"]
        assert record["ratings"] == {"Shedding in Dogs": 1, "Kid-Friendly Dog Breeds": 5}
    else:
        assert not record["ratings"] and "Editorial overview" in record["fields"]["breed_overview"]
    tool["save"](cache / (slug + ".json"), json.dumps(record).encode())
sample = (root / "multisite-shared-content/examples/dogtime/photos/beagle.jpg").read_bytes()
for url in (hero, image):
    tool["stage_image"](url, cache, lambda url, image: sample)
print("PASS DogTime sitemap, classic and editorial templates, ratings, photo selection and captions")

# Exercise the actual Mac failure without contacting DogTime. The pinned data in this test
# uses small sample profiles so the CI fixture does not depend on a live directory.
snapshot = {slug: json.loads((cache / f"{slug}.json").read_text()) for slug in ("poodle", "beagle")}
snapshot["beagle"]["fields"]["title"] = "Older Beagle"
for slug in ("snapshot-dog", "edited-dog"):
    snapshot[slug] = json.loads((cache / "fixture-dog.json").read_text())
    snapshot[slug]["fields"].update(title=slug.replace("-", " ").title(), slug=slug,
        breed_reference="https://dogtime.com/dog-breeds/" + slug)
raw = json.dumps(snapshot).encode()
with TemporaryDirectory() as temp, patch.object(stage, "CACHE", cache), \
        patch.object(stage, "SNAPSHOT_SHA256", sha256(raw).hexdigest()), \
        patch.object(stage, "build_opener") as opener, patch.object(stage.time, "sleep"):
    offline = Path(temp) / stage.SNAPSHOT
    offline.write_bytes(gzip.compress(raw))
    with patch.object(stage, "CACHE", Path(temp) / "empty"):
        opener.return_value.open.side_effect = HTTPError(stage.SITEMAP, 403, "Forbidden", {}, None)
        try:
            stage.prepare()
            raise AssertionError("A 403 without a snapshot must stop the import")
        except RuntimeError as error:
            assert "--snapshot" in str(error) and not (stage.CACHE / "directory.json").exists()
        opener.return_value.open.assert_called_once()
        opener.reset_mock()
    assert stage.prepare(offline) == "snapshot"
    opener.assert_not_called()
    # Safari's automatic decompression leaves a .json file on disk.
    offline.with_suffix("").write_bytes(raw)
    offline.unlink()
    assert stage.prepare(offline) == "snapshot"
    for error in (HTTPError(stage.SITEMAP, 403, "Forbidden", {}, None),
                  URLError("Tunnel connection failed: 403 Forbidden")):
        opener.return_value.open.side_effect = error
        assert stage.prepare() == "snapshot"
        opener.return_value.open.assert_called_once()
        opener.reset_mock()
    assert json.loads((cache / "snapshot/directory.json").read_text()) == list(snapshot)
    assert json.loads((cache / "beagle.json").read_text())["fields"]["title"] == "Beagle"
    with patch.object(stage, "CACHE", Path(temp) / "photos"):
        assert stage.prepare(offline, photos=True) == "snapshot"
        assert 1 <= opener.return_value.open.call_count <= 2
    offline.write_bytes(gzip.compress(b"{}"))
    try:
        stage.prepare(offline)
        raise AssertionError("Unverified snapshot accepted")
    except ValueError as error:
        assert "Invalid or incomplete" in str(error)
    assert json.loads((cache / "snapshot/poodle.json").read_text()) == snapshot["poodle"]
print("PASS DogTime blocked sitemap, photo denial, offline staging, Safari downloads and snapshot integrity")
