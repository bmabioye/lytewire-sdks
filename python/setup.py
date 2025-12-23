"""
Setup script for LyteWire Enterprise API Python SDK
"""

from setuptools import setup, find_packages

with open("README.md", "r", encoding="utf-8") as fh:
    long_description = fh.read()

setup(
    name="lytewire-enterprise-sdk",
    version="1.0.0",
    author="LyteWire",
    author_email="sdk@lytewire.com",
    description="Official LyteWire Enterprise API SDK for Python",
    long_description=long_description,
    long_description_content_type="text/markdown",
    url="https://github.com/lytewire/enterprise-sdk-python",
    packages=find_packages(),
    classifiers=[
        "Development Status :: 5 - Production/Stable",
        "Intended Audience :: Developers",
        "License :: OSI Approved :: MIT License",
        "Operating System :: OS Independent",
        "Programming Language :: Python :: 3",
        "Programming Language :: Python :: 3.8",
        "Programming Language :: Python :: 3.9",
        "Programming Language :: Python :: 3.10",
        "Programming Language :: Python :: 3.11",
        "Topic :: Software Development :: Libraries :: Python Modules",
        "Topic :: Internet :: WWW/HTTP",
    ],
    python_requires=">=3.8",
    install_requires=[
        "requests>=2.25.0",
        "typing-extensions>=4.0.0; python_version<'3.10'",
    ],
    extras_require={
        "dev": [
            "pytest>=7.0.0",
            "pytest-cov>=4.0.0",
            "black>=22.0.0",
            "isort>=5.0.0",
            "flake8>=4.0.0",
            "mypy>=1.0.0",
            "sphinx>=5.0.0",
            "sphinx-rtd-theme>=1.0.0",
        ],
    },
    project_urls={
        "Bug Reports": "https://github.com/lytewire/enterprise-sdk-python/issues",
        "Source": "https://github.com/lytewire/enterprise-sdk-python",
        "Documentation": "https://docs.lytewire.com/sdk/python",
    },
)