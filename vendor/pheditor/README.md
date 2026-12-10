# Pheditor

This directory contains [Pheditor 2.1.3](https://github.com/pheditor/pheditor/releases/tag/2.1.3) at commit `da912199e38b1d37668fceda0c3fd0fd12b35b99`. See [LICENSE](LICENSE) for its MIT license.

The Docker integration opens `/solaranzeige/config`. The usual `www/html` entry reaches the persisted application configuration. `pvforecast/live` reaches the persisted PVForecast configuration. Path checks keep the editor inside its config tree and these two volume roots. The image retains the existing default login and carries over the password and IP setting from the previous editor during an upgrade.

The tree opens under `/solaranzeige/config`. The Cron, web and PVForecast links expose the corresponding Docker volume paths. The Docker edition disables the Pheditor terminal.
