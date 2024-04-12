FROM php:8.3-cli-alpine

WORKDIR /app

COPY composer.json ./
COPY src ./src
COPY bin ./bin
COPY tests ./tests

RUN chmod +x /app/bin/cron-explain

ENTRYPOINT ["php", "/app/bin/cron-explain"]
CMD ["--help"]
