# Kapé Bella | Sales and inventory

Kapé Bella is a sales and inventory management system designed for a coffee shop. Customers place orders at a kiosk, and staff use a separate dashboard to check stock, review sales trends and print PDF receipts.

**Tools** · PHP · MySQL · JavaScript · Chart.js · TCPDF · Apache/XAMPP

## How it works

The PHP application stores records in MySQL. Three staff roles control dashboard access. Chart.js displays sales trends, and TCPDF generates receipts.

## Run locally with XAMPP

Use a local development machine with PHP 8.1 or newer, MySQL or MariaDB, Apache, and Composer. Enable MySQLi with mysqlnd and cURL in PHP. Apache needs to honor `.htaccess` and support `mod_access_compat`.

1. Clone this repository into the XAMPP `htdocs` folder as `kape-bella`. Open a terminal in the project folder and run `composer install` to install TCPDF for receipts.
2. Start MySQL and create an empty database named `kape_bela_db`. Select that database in phpMyAdmin and import [the schema and menu](database/kape_bela_db.sql). The import includes products, sizes and prices. Stock, customer orders and user accounts start empty.
3. Set `KAPE_DB_USER` and `KAPE_DB_PASSWORD` for both Apache and the PHP command line. Use a local database account with access to this database. The optional variables `KAPE_DB_HOST` and `KAPE_DB_NAME` default to `localhost` and `kape_bela_db`. On Windows, restart the XAMPP Control Panel and open a new terminal after changing environment variables. Start Apache.
4. Run `php tools/create-user.php demo owner` in the project folder. Save the generated password privately. The command also supports the roles `staff` and `accountant` with distinct usernames.
5. Open [staff login](http://localhost/kape-bella/loginpage.php) and sign in as `demo`. Add stock for a product and size with a listed price, then open the [customer kiosk](http://localhost/kape-bella/kiosk.php) to place a sample order.

## Project preview

[![Kapé Bella application preview](https://bongalosjeru.github.io/screenshots/kape-bella-1.png)](https://bongalosjeru.github.io/screenshots/kape-bella-1.png)

[Screen 1](https://bongalosjeru.github.io/screenshots/kape-bella-1.png) · [Screen 2](https://bongalosjeru.github.io/screenshots/kape-bella-2.png) · [Screen 3](https://bongalosjeru.github.io/screenshots/kape-bella-3.png) · [Screen 4](https://bongalosjeru.github.io/screenshots/kape-bella-4.png) · [Screen 5](https://bongalosjeru.github.io/screenshots/kape-bella-5.png)

[Jeru Bongalos’s portfolio](https://bongalosjeru.github.io/)
