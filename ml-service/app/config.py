"""Settings from the environment."""

from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    """All settings are optional; without a key the service answers by rules."""

    OPENAI_API_KEY: str = ""
    OPENAI_MODEL: str = ""
    # When set, every request except /health needs it in X-API-Key.
    ML_SERVICE_API_KEY: str = ""

    model_config = SettingsConfigDict(env_file=".env", extra="ignore")


settings = Settings()
