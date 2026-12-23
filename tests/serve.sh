#!/bin/bash
# Serves Kimai as a web host does, with nginx and PHP-FPM: serve.sh <folder of Kimai> <php version> <port>
set -eu
site=$(cd "$1" && pwd)
above=$(dirname "$site")
port=$3
run=$(mktemp -d)

cat > "$run/fpm.conf" <<END
[global]
error_log = $run/fpm.log
[www]
listen = 127.0.0.1:9000
pm = static
pm.max_children = 4
clear_env = no
catch_workers_output = yes
php_admin_value[error_log] = $above/php.log
php_admin_flag[log_errors] = on
php_admin_flag[display_errors] = off
END

cat > "$run/nginx.conf" <<END
pid $run/nginx.pid;
error_log $run/nginx.log;
events {}
http {
  include /etc/nginx/mime.types;
  access_log off;
  client_body_temp_path $run/body;
  proxy_temp_path $run/proxy;
  fastcgi_temp_path $run/fastcgi;
  uwsgi_temp_path $run/uwsgi;
  scgi_temp_path $run/scgi;
  server {
    listen 127.0.0.1:$port;
    root $site/public;
    index index.php;
    location / { try_files \$uri /index.php\$is_args\$args; }
    location ~ ^/index\.php(/|\$) {
      include /etc/nginx/fastcgi_params;
      fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
      fastcgi_pass 127.0.0.1:9000;
      fastcgi_buffer_size 64k;
      fastcgi_buffers 8 64k;
    }
  }
}
END

fpm=$(command -v "php-fpm$2" || echo "/usr/sbin/php-fpm$2")
"$fpm" -y "$run/fpm.conf"
nginx -c "$run/nginx.conf"
