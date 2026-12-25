// Talia for Android (J6a, 1.123.0): the phone's own app (:app), on what it will share with
// the watch (:core). Built by CI (no Android SDK in the
// assistant's image); see android/README.md.
// 1.135.0: Google's mirror of Maven Central first: Maven Central answers 429 to the CI runners at times
pluginManagement {
    repositories { google(); maven("https://maven-central.storage-download.googleapis.com/maven2/"); mavenCentral(); gradlePluginPortal() }
}
val central = "https://maven-central.storage-download.googleapis.com/maven2/"
dependencyResolutionManagement {
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories { google(); maven(central); mavenCentral() }
}
rootProject.name = "talia"
include(":app", ":core")
