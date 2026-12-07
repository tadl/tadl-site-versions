<?php

namespace TADL\SiteVersions;

function enrolled_host(): string {
	return $GLOBALS['wp']->legacy_host;
}
