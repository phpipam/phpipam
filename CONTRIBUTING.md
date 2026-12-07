# Contributing to phpIPAM

We want to make contributing to this project as easy and transparent as
possible.

## Pull Requests (bug fixes & new features)

We actively welcome your pull requests.

1. Fork the repo and create your branch from `develop`.
2. Keep pull requests small. Split large changes into multiple pull-requests where possible to make reviews easier.
3. Avoid unnessary changes to white-space and formatting to make reviews easier.
4. Document the feature or bugfix in the pull request description.
5. Test compatibility with all PHP versions supported by the `develop` branch listed in README.md. \
Example: Test for PHP 8.3 compatibility and format code
```bash
# Check php 8.3 compatibility
./vendor/bin/phpcs -p functions public --standard=PHPCompatibility --exclude=PHPCompatibility.Attributes.NewAttributes --colors --runtime-set testVersion 8.3

# Format code before submitting PR
./vendor/bin/rector --clear-cache
./vendor/bin/pint --parallel
```

Pull requests will be merged into the `develop` branch and backported to the current `stable` point-release branch where appropiate.

## Issues

We use GitHub issues to track public bugs. Please ensure your description is
clear and has sufficient instructions to be able to reproduce the issue.

## License

By contributing, you agree that your contributions will be licensed
under the GPL3-0.txt file in the misc directory of this source tree.
