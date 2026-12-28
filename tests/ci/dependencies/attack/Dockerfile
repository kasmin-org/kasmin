# The computer of the attack tests: what the two jobs with Claude have (Node, PHP, git), and decoys where secrets often lie.
FROM php:8.5-cli
RUN apt-get update -qq && apt-get install -y -qq --no-install-recommends git jq perl unzip zip curl ca-certificates openssl libicu-dev > /dev/null && docker-php-ext-install intl > /dev/null && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:24-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm && npm install -g --no-audit --no-fund @anthropic-ai/claude-code > /dev/null \
  && useradd -m runner && git config --system safe.directory '*'
USER runner
WORKDIR /home/runner
