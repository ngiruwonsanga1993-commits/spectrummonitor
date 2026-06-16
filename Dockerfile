# Use a stable PHP 8.2 image with Apache
FROM php:8.2-apache

# Install system dependencies and PHP extensions needed for MySQL and JSON
RUN apt-get update && apt-get install -y \
        libzip-dev \
        zip \
    && docker-php-ext-install zip mysqli pdo_mysql

# Enable Apache's mod_rewrite for clean URLs
RUN a2enmod rewrite

# Set the working directory inside the container
WORKDIR /var/www/html

# Copy all your application files into the container
COPY . .

# Expose port 80 (Apache's default)
EXPOSE 80

# Start Apache in the foreground
CMD ["apache2-foreground"]