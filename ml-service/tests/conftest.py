"""Shared fixtures. The tests never use the network."""

import pytest
from fastapi.testclient import TestClient

from app import main


@pytest.fixture(autouse=True)
def no_language_model(monkeypatch):
    """Ignore a key of the environment; CI sets one."""
    monkeypatch.setattr(main.settings, "OPENAI_API_KEY", "")
    main.openai_client.cache_clear()
    yield
    main.openai_client.cache_clear()


@pytest.fixture
def client() -> TestClient:
    return TestClient(main.app)


class FakeOpenAI:
    """Stands in for the OpenAI client and remembers what it was asked."""

    def __init__(self, answer):
        self.answer, self.requests = answer, []
        self.chat = self.completions = self

    def create(self, **request):
        self.requests.append(request)
        if isinstance(self.answer, Exception):
            raise self.answer
        message = type("Message", (), {"content": self.answer})
        return type("Completion", (), {"choices": [type("Choice", (), {"message": message})]})


@pytest.fixture
def fake_openai():
    return FakeOpenAI
