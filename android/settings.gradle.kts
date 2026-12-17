// Talia for Android (J6a, 1.123.0): a small app around the assistant's Talia screen. Built by CI (no Android SDK in the
// assistant's image); see android/README.md.
pluginManagement {
    repositories { google(); mavenCentral(); gradlePluginPortal() }
}
dependencyResolutionManagement {
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories { google(); mavenCentral() }
}
rootProject.name = "talia"
include(":app")
