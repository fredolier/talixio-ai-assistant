// Talia for Android (J6a, 1.123.0): a small app around the assistant's Talia screen. Built by CI (no Android SDK in the
// assistant's image); see android/README.md.
// 1.134.0: Google's mirror of Maven Central first: Maven Central answers 429 to the CI runners at times
pluginManagement {
    repositories { google(); maven("https://maven-central.storage-download.googleapis.com/maven2/"); mavenCentral(); gradlePluginPortal() }
}
val central = "https://maven-central.storage-download.googleapis.com/maven2/"
dependencyResolutionManagement {
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories { google(); maven(central); mavenCentral() }
}
rootProject.name = "talia"
include(":app")
