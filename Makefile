# Local gate before a PR: the checks .github/workflows/release-wporg.yml runs on a release tag.
PHP_IMAGE ?= php:8.1-cli
DOCKER_RUN = docker run --rm -v "$(CURDIR)":/app -w /app $(PHP_IMAGE)

.PHONY: check version js php i18n
check: version js php i18n

version:
	@v=$$(sed -n 's/^ \* Version:[[:space:]]*//p' order-list-enhancer.php | tr -d '[:space:]'); \
	c=$$(sed -n "s/.*ORDELIST_VERSION', '\([0-9.]*\)'.*/\1/p" order-list-enhancer.php | head -1); \
	s=$$(sed -n 's/^Stable tag:[[:space:]]*//p' readme.txt | tr -d '[:space:]'); \
	echo "version: header=$$v constant=$$c stable=$$s"; \
	[ -n "$$v" ] && [ "$$v" = "$$c" ] && [ "$$v" = "$$s" ] && grep -qF "= $$v =" readme.txt

js:
	@set -e; for f in $$(ls tests/*/*.cjs tests/*/*.js | grep -v '/lib/'); do echo "--- $$f"; node "$$f"; done

php:
	@$(DOCKER_RUN) sh -ec 'for f in $$(find . -name "*.php" -not -path "./dist/*"); do php -l "$$f" >/dev/null; done; \
	  for f in $$(ls tests/*/*.php | grep -v /it-); do echo "--- $$f"; php "$$f"; done'

i18n:
	@$(DOCKER_RUN) bash -ec 'apt-get update -qq; apt-get install -y -qq gettext >/dev/null 2>&1; bash bin/make-pot --check; bash bin/check-mo'
