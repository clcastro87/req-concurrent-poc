FROM php:8.2-cli

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libssl-dev \
    libcurl4-openssl-dev \
    pkg-config \
    && rm -rf /var/lib/apt/lists/*

# Install Swoole extension
RUN pecl install swoole \
    && docker-php-ext-enable swoole

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Enable coroutines in Swoole CLI
RUN echo "swoole.use_shortname = 'On'" >> /usr/local/etc/php/conf.d/docker-php-ext-swoole.ini

CMD ["tail", "-f", "/dev/null"]
