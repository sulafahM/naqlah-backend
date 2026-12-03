"""Verify that the deployed extractor can load its dictionary and recognize SQL."""

from .laravel_bridge import extract


if __name__ == "__main__":
    result = extract({"source_type": "practical_work", "text": "SQL"})
    if "sql" not in result["candidate_skills"]:
        raise SystemExit("Practical-work smoke test failed to extract SQL.")
    print("Practical-work extraction smoke test passed.")
