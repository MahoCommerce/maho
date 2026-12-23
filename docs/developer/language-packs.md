---
description: Install and contribute to Maho language packs via Composer to localize your ecommerce store, using the official translation platform for fixes and new phrasings.
---

# Language packs

## Introduction

Maho natively provides many language packs to allow you to create a great
ecommerce project in the language that your market requires.

[Check the complete list of official installable language packs for Maho](https://packagist.org/?query=maho-language){target=_blank}

## Install a language pack

From within your project folder, simply

```
composer require mahocommerce/maho-language-xx_xx
```

!!! note
    Remember to replace `xx_xx` with the code of the locale you're about to install.

## Language packs for the development version

A released language pack belongs to a released Maho version. If your project runs the `main` branch of Maho,
install the development version of the pack. It has the translations of the new texts and email templates:

```
composer require mahocommerce/maho-language-xx_xx:dev-main
```

Do not use it with a released Maho version. Its email templates can need features that your version does not have.

## Contribute to a translation

If your language pack has a mistake, or you want to rephrase one of the translations, head over to
[Maho's translation platform](https://translate.mahocommerce.com/){target=_blank}, select the language you
want to work on and go from there.

For any question, feel free to contact us via any of the links in the footer of this website.