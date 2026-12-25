"""Answers questions about company policies from the documents in app/policies.

The search compares words (TF-IDF). With an OpenAI key a language model writes
the answer from the sections that were found; without one the user gets the
best section itself.
"""

import logging
import re
from pathlib import Path
from typing import Any, NamedTuple

from sklearn.feature_extraction.text import TfidfVectorizer

from app.schemas import PolicyAnswer

logger = logging.getLogger(__name__)

NOTHING_FOUND = "The policy documents do not say anything about this. Please ask the HR department."
# Below this similarity a section shares only everyday words with the question.
MIN_SIMILARITY = 0.12

# Words of the question that the documents call differently.
SYNONYMS = {
    r"\b(vacation|holiday trip|time off)\b": "annual leave",
    r"\b(work|working) from home\b|\bhome ?office\b": "remote work",
    r"\b(maternity|paternity|baby|newborn)\b": "parental leave",
    r"\b(ill|illness|doctor)\b": "sick leave",
    r"\b(funeral|death|died)\b": "bereavement leave",
    r"\b(late|lateness)\b": "tardiness tardy",
    r"\b(gift|present)s?\b": "gifts vendors",
}


class Section(NamedTuple):
    """A numbered section of a policy."""

    source: str
    text: str


def load(directory: Path) -> list[Section]:
    """Read the documents: '# Title', then sections that begin with '## '."""
    sections = []
    for file in sorted(directory.glob("*.md")):
        title, *parts = re.split(r"^## ", file.read_text(encoding="utf-8"), flags=re.MULTILINE)
        name = title.strip().removeprefix("# ").splitlines()[0]
        for part in parts:
            heading, _, body = part.partition("\n")
            sections.append(Section(f"{name}: {heading.strip()}", f"{heading.strip()}\n{body.strip()}"))
    return sections


class PolicySearch:
    """Search over the sections, with an optional language model for the answer."""

    def __init__(self, directory: Path) -> None:
        self.sections = load(directory)
        self._vectorizer = TfidfVectorizer(stop_words="english", ngram_range=(1, 2), sublinear_tf=True)
        self._matrix = self._vectorizer.fit_transform(s.text for s in self.sections)

    def find(self, question: str, count: int = 3) -> list[Section]:
        """Return the best sections, the best first."""
        text = question.lower()
        for pattern, words in SYNONYMS.items():
            if re.search(pattern, text):
                text += " " + words
        similarity = (self._matrix @ self._vectorizer.transform([text]).T).toarray().ravel()
        best = similarity.argsort()[::-1][:count]
        return [self.sections[i] for i in best if similarity[i] >= MIN_SIMILARITY]

    def answer(self, question: str, client: Any = None, model: str = "") -> PolicyAnswer:
        """Answer a question and name the sections it comes from."""
        found = self.find(question)
        if not found:
            return PolicyAnswer(answer=NOTHING_FOUND, sources=[])
        if client is not None and (text := self._write(client, model, question, found)):
            return PolicyAnswer(answer=text, sources=[s.source for s in found], method="openai")
        return PolicyAnswer(answer=found[0].text, sources=[found[0].source])

    @staticmethod
    def _write(client: Any, model: str, question: str, found: list[Section]) -> str | None:
        try:
            answer = client.chat.completions.create(
                model=model,
                messages=[
                    {"role": "system", "content": (
                        "Answer the question only from the policy sections below, in at most five sentences. "
                        "If they do not contain the answer, say so.\n\n"
                        + "\n\n".join(f"[{s.source}]\n{s.text}" for s in found)
                    )},
                    {"role": "user", "content": question},
                ],
            )
            return (answer.choices[0].message.content or "").strip() or None
        except Exception as e:  # noqa: BLE001 - network, key, quota: the section itself is still an answer
            logger.warning("OpenAI failed, returning the section: %s", type(e).__name__)
            return None
