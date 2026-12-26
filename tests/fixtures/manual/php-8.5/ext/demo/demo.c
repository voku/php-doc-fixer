#define DEMO_CHECK_LENGTH(length) \
	if (length > 10) { \
		zend_argument_value_error(1, "is too long"); \
	}

static PHP_INI_MH(OnUpdateDemo)
{
	if (stage == PHP_INI_STAGE_RUNTIME) {
		return FAILURE;
	}
	return SUCCESS;
}

PHP_INI_BEGIN()
	STD_PHP_INI_ENTRY("demo.all",	"1",	PHP_INI_ALL,	OnUpdateLong,	all,	zend_demo_globals,	demo_globals)
	STD_PHP_INI_BOOLEAN("demo.perdir",	"1",	PHP_INI_SYSTEM|PHP_INI_PERDIR,	OnUpdateBool,	perdir,	zend_demo_globals,	demo_globals)
	PHP_INI_ENTRY("demo.stage",	NULL,	PHP_INI_ALL,	OnUpdateDemo)
#ifdef DEMO
	PHP_INI_ENTRY("demo.twice",	NULL,	PHP_INI_ALL,	NULL)
#else
	PHP_INI_ENTRY("demo.twice",	NULL,	PHP_INI_SYSTEM,	NULL)
#endif
#ifdef DEMO
	PHP_INI_ENTRY("demo.once",	NULL,	PHP_INI_ALL,	NULL)
#else
	PHP_INI_ENTRY("demo.once",	NULL,	PHP_INI_SYSTEM,	NULL)
#endif
PHP_INI_END()

static void demo_fail(void)
{
	zend_throw_exception(demo_ce_demo_exception, "failed", 0);
}

PHP_FUNCTION(demo_throws)
{
	DEMO_CHECK_LENGTH(1);
	demo_fail();
}

PHP_FUNCTION(demo_types)
{
	RETURN_FALSE;
}

PHP_METHOD(Demo_Shape, create)
{
	RETURN_NULL();
}

PHP_METHOD(Demo_Circle, area)
{
	RETURN_DOUBLE(1);
}
