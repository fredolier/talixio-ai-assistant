// Talia for Windows (1.313.0): her screens and her turn are the phone's (android/screens, android/core); see README.md.
pluginManagement {
    repositories { maven("https://maven-central.storage-download.googleapis.com/maven2/"); mavenCentral(); gradlePluginPortal(); google() }
}
dependencyResolutionManagement {
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories { maven("https://maven-central.storage-download.googleapis.com/maven2/"); mavenCentral(); google() }
}
rootProject.name = "talia-pc"
include(":core")
project(":core").projectDir = file("../android/core")
