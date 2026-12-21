"""Build two offline import fixtures using the same parser and photo cache as the live command."""
import json
from pathlib import Path
import runpy
import sys

root = Path(__file__).resolve().parents[2]
tool = runpy.run_path(str(root / "tools/stage-dogtime-breeds.py"))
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
