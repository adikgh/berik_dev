<?php
// Үлгі: config/db.php етіп көшіріп, мәндерін жазыңыз. Нағыз db.php git-ке кірмейді.
class db {
	public static $host = 'localhost';
	public static $user = 'root';
	public static $pass = '';
	public static $name = 'berik_005';
	public static $connect = null;

	public function __construct() {
		self::$connect = mysqli_connect(self::$host, self::$user, self::$pass, self::$name);
	}
	public static function query($sql) { return mysqli_query(self::$connect, $sql); }
}
