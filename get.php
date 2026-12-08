<?php include "config/core.php";
	// Кіру: dev_staff тізіміндегілер (5 рөл). Пароль → керек болса WhatsApp коды (config/auth.php)
	dev_base_main(); // кіру әрқашан негізгі базада (екі базаға бір кіру)
	auth_routes([1, 2, 3, 4, 5], 'dev');
	exit('none');
