# Plugin build instructions

Run the following from the repository root.

```bash
bash scripts/build-plugin.sh
```

The default output is `dist/chriss-swim-training-progress-evaluation-<commit>.zip`. The commit is the first 12 characters of the current Git revision. Local tracked or untracked changes add `-dirty` to the filename. The ignored `dist/` and `build/` directories do not affect this marker.

To choose a version name or an explicit output path, use one of the following commands.

```bash
bash scripts/build-plugin.sh -release 1.6.0
bash scripts/build-plugin.sh /path/to/plugin.zip
```

Version naming does not create a tag or publish a release. The script requires Composer, zip and unzip. Composer installs runtime dependencies into a temporary staging directory. The resulting archive contains the plugin directory at its root. Development files, `dist/`, and `build/` are excluded. The build refuses to include PDF files, nested ZIP archives, or symbolic links.

The existing staging interface remains available for the production-staging workflow.

```bash
bash build-release.sh --stage-only /path/to/new-staging-directory
```

The staging destination must not already exist. The legacy `build-release.sh` entry point also accepts an output path or invokes the default commit-named build without arguments.

PowerShell users can run `./build-release.ps1` for the same default naming, or `./build-release.ps1 -Release 1.6.0` for a version-named ZIP. The PowerShell builder also requires Composer.

For isolated packaging regression checks, run `bash tests/build-plugin-test.sh`. These checks use a synthetic Git repository and a local Composer stub.
