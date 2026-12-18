"""Build the record catalog served by the PHP backend from dataset/train.csv.

Takes a deterministic, class-balanced sample (first N rows of each label
in file order) so the catalog is reproducible and small enough to ship
inside the backend image.

Usage:  python dataset/scripts/build_catalog.py [--per-class 100]
"""
import argparse
import csv
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "dataset" / "train.csv"
DST = ROOT / "backend-php" / "data" / "records.csv"


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--per-class", type=int, default=100)
    args = parser.parse_args()

    counts: dict[str, int] = {}
    rows = []
    with SRC.open(newline="", encoding="utf-8") as fh:
        reader = csv.DictReader(fh)
        fields = [f for f in reader.fieldnames if f not in ("", "Unnamed: 0")]
        for row in reader:
            label = row["satisfaction"]
            if counts.get(label, 0) >= args.per_class:
                continue
            if not row["Arrival Delay in Minutes"]:
                continue  # skip the few rows with a missing delay value
            counts[label] = counts.get(label, 0) + 1
            rows.append({f: row[f] for f in fields})
            if len(counts) == 2 and all(c >= args.per_class for c in counts.values()):
                break

    DST.parent.mkdir(parents=True, exist_ok=True)
    with DST.open("w", newline="", encoding="utf-8") as fh:
        writer = csv.DictWriter(fh, fieldnames=fields, lineterminator="\n")
        writer.writeheader()
        writer.writerows(rows)
    print(f"Wrote {len(rows)} records to {DST.relative_to(ROOT)} {counts}")


if __name__ == "__main__":
    main()
