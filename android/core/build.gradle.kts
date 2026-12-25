// What the phone and, later, the watch share: the pairing, the assistant's API, a spoken turn's rules. Plain Kotlin, no
// Android in it: its tests run without an Android SDK (gradle :core:test).
plugins {
    id("org.jetbrains.kotlin.jvm")
    id("java-test-fixtures")
}

kotlin {
    compilerOptions { jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17) }
}
java {
    sourceCompatibility = JavaVersion.VERSION_17
    targetCompatibility = JavaVersion.VERSION_17
}

dependencies {
    compileOnly("org.json:json:20240303") // Android has it built in
    testImplementation("org.json:json:20240303")
    testImplementation(kotlin("test-junit"))
}
